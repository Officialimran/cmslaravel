<?php

namespace Tests\Feature\Website;

use App\Models\SiteOption;
use App\Services\SiteOptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * What visitors get: the public `siteoption` API and the site options rendered on the website.
 */
class PublicSiteOptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_endpoint_returns_every_section_with_nulls_while_nothing_is_configured(): void
    {
        $this->travelTo('2031-06-01 12:00:00');
        config(['app.name' => 'Example']);

        $this->getJson('/api/v1/siteoption')
            ->assertOk()
            ->assertExactJson(['data' => [
                'branding' => ['primary_logo' => null, 'secondary_logo' => null, 'footer_logo' => null, 'favicon' => null],
                'footer' => ['content' => null, 'copyright' => '© 2031 Example. All rights reserved.'],
                'social_links' => [],
                'contact' => [
                    'phone_1' => null, 'phone_1_url' => null, 'phone_2' => null, 'phone_2_url' => null,
                    'email_1' => null, 'email_1_url' => null, 'email_2' => null, 'email_2_url' => null,
                ],
                'addresses' => ['general' => null, 'office' => null, 'corporate_office' => null],
                'map' => ['address' => null, 'embed_url' => null, 'url' => null],
            ]]);
    }

    public function test_endpoint_returns_public_image_urls_contact_links_and_only_active_social_links(): void
    {
        Storage::fake('public');
        $this->travelTo('2031-06-01 12:00:00');
        SiteOption::create(['key' => 'primary_logo', 'value' => 'site/logos/logo.png']);
        SiteOption::create(['key' => 'phone_1', 'value' => '+1 (555) 010-0000']);
        SiteOption::create(['key' => 'phone_2', 'value' => '020 7946 0000']);
        SiteOption::create(['key' => 'email_2', 'value' => 'hello@example.com']);
        SiteOption::create(['key' => 'copyright_text', 'value' => 'Copyright {year} {site}']);
        SiteOption::create(['key' => 'corporate_office_address', 'value' => "3 Corporate Way\nSpringfield"]);
        SiteOption::create(['key' => 'social_links', 'value' => [
            ['id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', 'platform' => 'linkedin', 'label' => null, 'url' => 'https://linkedin.com/x', 'icon_path' => 'site/social-icons/in.png', 'is_active' => true],
            ['id' => '1b9d6bcd-bbfd-4b2d-9b5d-ab8dfbbd4bed', 'platform' => 'x', 'label' => null, 'url' => 'https://x.com/x', 'icon_path' => null, 'is_active' => false],
            ['id' => '6ec0bd7f-11c0-43da-975e-2a8ad9ebae0b', 'platform' => 'other', 'label' => 'Blog', 'url' => 'https://blog.example.com', 'icon_path' => null, 'is_active' => true],
        ]]);
        config(['app.name' => 'Example']);

        $response = $this->getJson('/api/v1/siteoption');

        $response->assertOk()
            ->assertJsonPath('data.contact.phone_1_url', 'tel:+15550100000')
            ->assertJsonPath('data.contact.phone_2_url', 'tel:02079460000')
            ->assertJsonPath('data.contact.email_1', null)
            ->assertJsonPath('data.contact.email_2_url', 'mailto:hello@example.com')
            ->assertJsonPath('data.footer.copyright', 'Copyright 2031 Example')
            ->assertJsonPath('data.addresses.corporate_office', "3 Corporate Way\nSpringfield")
            ->assertJsonCount(2, 'data.social_links')
            ->assertJsonPath('data.social_links.0', ['platform' => 'linkedin', 'name' => 'LinkedIn', 'url' => 'https://linkedin.com/x', 'icon_url' => '/storage/site/social-icons/in.png'])
            ->assertJsonPath('data.social_links.1.name', 'Blog')
            ->assertJsonPath('data.social_links.1.icon_url', null);
        $this->assertStringEndsWith('/storage/site/logos/logo.png', $response->json('data.branding.primary_logo'));
    }

    public function test_a_plain_address_becomes_an_embeddable_map_and_a_maps_link(): void
    {
        SiteOption::create(['key' => 'google_maps_address', 'value' => "1 Example St\nSpringfield"]);

        $this->getJson('/api/v1/siteoption')
            ->assertJsonPath('data.map', [
                'address' => "1 Example St\nSpringfield",
                'embed_url' => 'https://maps.google.com/maps?q=1%20Example%20St%20Springfield&output=embed',
                'url' => 'https://www.google.com/maps/search/?api=1&query=1%20Example%20St%20Springfield',
            ]);
    }

    public function test_a_google_maps_embed_link_is_used_as_given(): void
    {
        SiteOption::create(['key' => 'google_maps_address', 'value' => 'https://www.google.com/maps/embed?pb=abc']);

        $this->getJson('/api/v1/siteoption')
            ->assertJsonPath('data.map', ['address' => null, 'embed_url' => 'https://www.google.com/maps/embed?pb=abc', 'url' => null]);
    }

    public function test_saving_options_refreshes_the_cached_payload(): void
    {
        $this->getJson('/api/v1/siteoption')->assertJsonPath('data.contact.phone_1', null);

        app(SiteOptionService::class)->update(['phone_1' => '555 0100']);

        $this->getJson('/api/v1/siteoption')->assertJsonPath('data.contact.phone_1', '555 0100');
    }

    public function test_notification_emails_are_never_exposed_publicly(): void
    {
        SiteOption::create(['key' => 'notification_emails', 'value' => ['private-inbox@example.com']]);

        $this->getJson('/api/v1/siteoption')
            ->assertOk()
            ->assertJsonMissingPath('data.notification_emails')
            ->assertDontSee('private-inbox@example.com');
        $this->view('welcome')->assertDontSee('private-inbox@example.com');
    }

    public function test_website_renders_logos_favicon_footer_and_contact_details(): void
    {
        Storage::fake('public');
        SiteOption::create(['key' => 'primary_logo', 'value' => 'site/logos/header.png']);
        SiteOption::create(['key' => 'footer_logo', 'value' => 'site/logos/footer.png']);
        SiteOption::create(['key' => 'favicon', 'value' => 'site/favicons/icon.png']);
        SiteOption::create(['key' => 'email_1', 'value' => 'hello@example.com']);
        SiteOption::create(['key' => 'phone_2', 'value' => '+44 20 7946 0000']);
        SiteOption::create(['key' => 'office_address', 'value' => "2 Office Road\nSpringfield"]);
        SiteOption::create(['key' => 'copyright_text', 'value' => 'All rights reserved by Example.']);
        SiteOption::create(['key' => 'social_links', 'value' => [
            ['id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', 'platform' => 'youtube', 'label' => null, 'url' => 'https://youtube.com/@example', 'icon_path' => null, 'is_active' => true],
        ]]);

        $this->view('welcome')
            ->assertSee('<link rel="icon" href="/storage/site/favicons/icon.png">', false)
            ->assertSee('src="/storage/site/logos/header.png"', false)
            ->assertSee('src="/storage/site/logos/footer.png"', false)
            ->assertSee('href="mailto:hello@example.com"', false)
            ->assertSee('href="tel:+442079460000"', false)
            ->assertSee('2 Office Road<br />', false)
            ->assertSee('href="https://youtube.com/@example"', false)
            ->assertSee('All rights reserved by Example.');
    }

    public function test_website_escapes_html_in_text_options(): void
    {
        SiteOption::create(['key' => 'footer_content', 'value' => '<script>alert(1)</script>']);

        $this->view('welcome')
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
