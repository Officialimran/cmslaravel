<?php

namespace Tests\Feature\AdminPanel;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\SiteOption;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Global website settings in the Inertia admin panel (Appearance → Site Options).
 */
class SiteOptionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get('/admin/site-options')->assertRedirect('/admin/login');
    }

    public function test_admin_without_settings_permissions_cannot_open_or_change_site_options(): void
    {
        $editor = $this->createAdmin(AdminRole::Editor);

        $this->actingAs($editor, Admin::WEB_GUARD)->get('/admin/site-options')->assertForbidden();
        $this->from('/admin/dashboard')
            ->put('/admin/site-options', ['phone_1' => '123'])
            ->assertRedirect('/admin/dashboard')
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');

        $this->assertDatabaseCount('site_options', 0);
    }

    public function test_page_shows_the_saved_options_and_the_platform_choices(): void
    {
        SiteOption::create(['key' => 'phone_1', 'value' => '+1 555 0100']);
        SiteOption::create(['key' => 'social_links', 'value' => [
            ['id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', 'platform' => 'facebook', 'label' => null, 'url' => 'https://facebook.com/acme', 'icon_path' => null, 'is_active' => false],
        ]]);

        $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD)
            ->get('/admin/site-options')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SiteOptions/Edit')
                ->where('options.phone_1', '+1 555 0100')
                ->where('options.phone_2', null)
                ->where('options.email_1', null)
                ->where('options.notification_emails', [])
                ->where('options.primary_logo_url', null)
                ->where('options.social_links.0.platform', 'facebook')
                ->where('options.social_links.0.is_active', false)
                ->where('platforms.0', ['value' => 'facebook', 'label' => 'Facebook'])
                ->etc());
    }

    public function test_admin_saves_text_options_logos_and_social_links(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->createAdmin(AdminRole::Manager), Admin::WEB_GUARD)
            ->from('/admin/site-options')
            ->put('/admin/site-options', [
                'primary_logo' => UploadedFile::fake()->image('logo.png', 600, 200),
                'favicon' => UploadedFile::fake()->image('favicon.png', 64, 64),
                'phone_1' => '+1 (555) 010-0000',
                'phone_2' => '+1 (555) 010-0001',
                'email_1' => 'hello@example.com',
                'email_2' => 'support@example.com',
                'office_address' => "1 Example Street\nSpringfield",
                'copyright_text' => '© {year} Example Co.',
                'social_links' => [
                    ['platform' => 'linkedin', 'url' => 'https://linkedin.com/company/example', 'is_active' => '1', 'icon' => UploadedFile::fake()->image('in.png', 64, 64)],
                    ['platform' => 'other', 'label' => 'Blog', 'url' => 'https://blog.example.com', 'is_active' => '0'],
                ],
            ]);

        $response->assertRedirect('/admin/site-options')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast.message', 'Site options saved.');

        $this->assertSame('hello@example.com', SiteOption::firstWhere('key', 'email_1')->value);
        $this->assertSame('support@example.com', SiteOption::firstWhere('key', 'email_2')->value);
        $this->assertSame('+1 (555) 010-0001', SiteOption::firstWhere('key', 'phone_2')->value);
        $this->assertSame("1 Example Street\nSpringfield", SiteOption::firstWhere('key', 'office_address')->value);

        $logo = SiteOption::firstWhere('key', 'primary_logo')->value;
        $this->assertStringStartsWith('site/logos/', $logo);
        Storage::disk('public')->assertExists([$logo, SiteOption::firstWhere('key', 'favicon')->value]);

        $links = SiteOption::firstWhere('key', 'social_links')->value;
        $this->assertCount(2, $links);
        $this->assertSame(['linkedin', 'other'], array_column($links, 'platform'));
        $this->assertSame([true, false], array_column($links, 'is_active'));
        $this->assertSame('Blog', $links[1]['label']);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $links[0]['id']);
        Storage::disk('public')->assertExists($links[0]['icon_path']);
    }

    public function test_options_left_out_of_the_request_are_not_changed(): void
    {
        SiteOption::create(['key' => 'email_1', 'value' => 'keep@example.com']);

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->put('/admin/site-options', ['phone_1' => '555 0100'])
            ->assertSessionHasNoErrors();

        $this->assertSame('keep@example.com', SiteOption::firstWhere('key', 'email_1')->value);
        $this->assertSame('555 0100', SiteOption::firstWhere('key', 'phone_1')->value);
    }

    public function test_replacing_or_removing_a_logo_deletes_the_previous_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('site/logos/old-header.png', 'old');
        Storage::disk('public')->put('site/logos/old-footer.png', 'old');
        SiteOption::create(['key' => 'primary_logo', 'value' => 'site/logos/old-header.png']);
        SiteOption::create(['key' => 'footer_logo', 'value' => 'site/logos/old-footer.png']);

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->put('/admin/site-options', [
                'primary_logo' => UploadedFile::fake()->image('new.png', 600, 200),
                'remove_footer_logo' => '1',
            ])
            ->assertSessionHasNoErrors();

        Storage::disk('public')->assertMissing(['site/logos/old-header.png', 'site/logos/old-footer.png']);
        $newLogo = SiteOption::firstWhere('key', 'primary_logo')->value;
        Storage::disk('public')->assertExists($newLogo);
        $this->assertNull(SiteOption::firstWhere('key', 'footer_logo')->value);
    }

    public function test_resaving_social_links_keeps_ids_and_icons_and_deletes_icons_of_removed_links(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('site/social-icons/fb.png', 'fb');
        Storage::disk('public')->put('site/social-icons/x.png', 'x');
        $facebookId = '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d';
        SiteOption::create(['key' => 'social_links', 'value' => [
            ['id' => $facebookId, 'platform' => 'facebook', 'label' => null, 'url' => 'https://facebook.com/a', 'icon_path' => 'site/social-icons/fb.png', 'is_active' => true],
            ['id' => '1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed', 'platform' => 'x', 'label' => null, 'url' => 'https://x.com/a', 'icon_path' => 'site/social-icons/x.png', 'is_active' => true],
        ]]);

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->put('/admin/site-options', ['social_links' => [
                ['platform' => 'youtube', 'url' => 'https://youtube.com/@a'],
                ['id' => $facebookId, 'platform' => 'facebook', 'url' => 'https://facebook.com/b'],
            ]])
            ->assertSessionHasNoErrors();

        $links = SiteOption::firstWhere('key', 'social_links')->value;
        $this->assertSame(['youtube', 'facebook'], array_column($links, 'platform'));
        $this->assertSame($facebookId, $links[1]['id']);
        $this->assertSame('https://facebook.com/b', $links[1]['url']);
        $this->assertSame('site/social-icons/fb.png', $links[1]['icon_path']);
        Storage::disk('public')->assertExists('site/social-icons/fb.png');
        Storage::disk('public')->assertMissing('site/social-icons/x.png');
    }

    public function test_sending_an_empty_social_links_value_clears_the_list(): void
    {
        SiteOption::create(['key' => 'social_links', 'value' => [
            ['id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', 'platform' => 'facebook', 'label' => null, 'url' => 'https://facebook.com/a', 'icon_path' => null, 'is_active' => true],
        ]]);

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->put('/admin/site-options', ['social_links' => ''])
            ->assertSessionHasNoErrors();

        $this->assertSame([], SiteOption::firstWhere('key', 'social_links')->value);
    }

    public function test_invalid_options_are_rejected_with_readable_messages(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->from('/admin/site-options')
            ->put('/admin/site-options', [
                'email_2' => 'not-an-email',
                'phone_2' => 'call me',
                'google_maps_address' => 'https://evil.example.com/maps/embed?x=1',
                'social_links' => [
                    ['platform' => 'myspace', 'url' => 'javascript:alert(1)'],
                ],
            ])
            ->assertRedirect('/admin/site-options')
            ->assertSessionHasErrors([
                'email_2' => 'The email 2 field must be a valid email address.',
                'phone_2' => 'The phone number 2 may only contain digits, spaces and + ( ) - . /',
                'google_maps_address' => 'Enter a street address, or a Google Maps embed link (Share → Embed a map).',
                'social_links.0.platform' => 'The selected platform is invalid.',
                'social_links.0.url' => 'The URL field must be a valid URL.',
            ]);

        $this->assertDatabaseCount('site_options', 0);
    }

    public function test_notification_emails_are_saved_in_order_and_an_empty_value_clears_them(): void
    {
        $admin = $this->createAdmin();

        $this->actingAs($admin, Admin::WEB_GUARD)
            ->put('/admin/site-options', ['notification_emails' => ['sales@example.com', 'ops@example.com']])
            ->assertSessionHasNoErrors();

        $this->assertSame(['sales@example.com', 'ops@example.com'], SiteOption::firstWhere('key', 'notification_emails')->value);

        $this->put('/admin/site-options', ['notification_emails' => ''])->assertSessionHasNoErrors();

        $this->assertSame([], SiteOption::firstWhere('key', 'notification_emails')->value);
    }

    public function test_notification_emails_must_be_valid_and_unique(): void
    {
        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->from('/admin/site-options')
            ->put('/admin/site-options', ['notification_emails' => ['Sales@example.com', 'sales@example.com', 'nope', '']])
            ->assertRedirect('/admin/site-options')
            ->assertSessionHasErrors([
                'notification_emails.1' => 'This email address is already in the list.',
                'notification_emails.2' => 'The notification email field must be a valid email address.',
                'notification_emails.3' => 'Enter an email address or remove the empty row.',
            ]);

        $this->assertDatabaseCount('site_options', 0);
    }

    public function test_a_pasted_google_maps_iframe_is_stored_as_its_embed_link(): void
    {
        $iframe = '<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12&amp;z=1" width="600" height="450" loading="lazy"></iframe>';

        $this->actingAs($this->createAdmin(), Admin::WEB_GUARD)
            ->put('/admin/site-options', ['google_maps_address' => $iframe])
            ->assertSessionHasNoErrors();

        $this->assertSame('https://www.google.com/maps/embed?pb=!1m18!1m12&z=1', SiteOption::firstWhere('key', 'google_maps_address')->value);
    }
}
