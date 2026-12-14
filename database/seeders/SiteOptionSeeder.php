<?php

namespace Database\Seeders;

use App\Services\SiteOptionService;
use Illuminate\Database\Seeder;

/**
 * Placeholder site options for local development (contact details, addresses, social links).
 * Logos are left empty so the website falls back to the application name.
 */
class SiteOptionSeeder extends Seeder
{
    public function run(SiteOptionService $siteOptions): void
    {
        $siteOptions->update([
            'footer_content' => 'A modern content platform. Edit this text in the admin panel under Appearance → Site Options.',
            'copyright_text' => '© {year} {site}. All rights reserved.',
            'phone_1' => '+1 (555) 010-0000',
            'phone_2' => '+1 (555) 010-0001',
            'email_1' => 'hello@example.com',
            'email_2' => 'support@example.com',
            'notification_emails' => ['forms@example.com'],
            'general_address' => "100 Example Street\nSpringfield, ST 00000",
            'office_address' => "200 Sample Avenue, Suite 10\nSpringfield, ST 00000",
            'corporate_office_address' => "300 Placeholder Road\nSpringfield, ST 00000",
            'google_maps_address' => 'Times Square, New York, NY',
            'social_links' => [
                ['platform' => 'facebook', 'url' => 'https://facebook.com/', 'is_active' => true],
                ['platform' => 'instagram', 'url' => 'https://instagram.com/', 'is_active' => true],
                ['platform' => 'linkedin', 'url' => 'https://linkedin.com/', 'is_active' => true],
                ['platform' => 'youtube', 'url' => 'https://youtube.com/', 'is_active' => false],
            ],
        ]);
    }
}
