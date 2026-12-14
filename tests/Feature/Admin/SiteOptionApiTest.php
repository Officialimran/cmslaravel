<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\SiteOption;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Site options through the token-authenticated admin API.
 */
class SiteOptionApiTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    public function test_returns_401_without_a_token(): void
    {
        $this->getJson('/api/v1/admin/site-options')->assertUnauthorized();
    }

    public function test_returns_403_for_an_admin_without_settings_permissions(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->putJson('/api/v1/admin/site-options', ['phone_1' => '555 0100'])
            ->assertForbidden();

        $this->assertDatabaseCount('site_options', 0);
    }

    public function test_manager_reads_every_option_including_inactive_social_links(): void
    {
        SiteOption::create(['key' => 'email_1', 'value' => 'hello@example.com']);
        SiteOption::create(['key' => 'notification_emails', 'value' => ['forms@example.com']]);
        SiteOption::create(['key' => 'social_links', 'value' => [
            ['id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', 'platform' => 'x', 'label' => null, 'url' => 'https://x.com/a', 'icon_path' => null, 'is_active' => false],
        ]]);

        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->getJson('/api/v1/admin/site-options')
            ->assertOk()
            ->assertJsonPath('data.email_1', 'hello@example.com')
            ->assertJsonPath('data.phone_1', null)
            ->assertJsonPath('data.notification_emails', ['forms@example.com'])
            ->assertJsonPath('data.favicon_url', null)
            ->assertJsonPath('data.social_links.0.id', '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d')
            ->assertJsonPath('data.social_links.0.is_active', false);
    }

    public function test_update_changes_only_the_options_sent_and_returns_the_result(): void
    {
        SiteOption::create(['key' => 'email_1', 'value' => 'keep@example.com']);

        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->putJson('/api/v1/admin/site-options', [
                'phone_2' => '555 0100',
                'social_links' => [['platform' => 'github', 'url' => 'https://github.com/example', 'is_active' => true]],
            ])
            ->assertOk()
            ->assertJsonPath('data.phone_2', '555 0100')
            ->assertJsonPath('data.email_1', 'keep@example.com')
            ->assertJsonPath('data.social_links.0.platform', 'github');

        $this->assertSame('555 0100', SiteOption::firstWhere('key', 'phone_2')->value);
    }

    public function test_returns_422_for_a_social_link_without_a_url(): void
    {
        $this->asAdmin($this->createAdmin())
            ->putJson('/api/v1/admin/site-options', ['social_links' => [['platform' => 'facebook']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['social_links.0.url' => 'The URL field is required.']);
    }
}
