<?php

namespace Tests\Unit\Rules;

use App\Rules\MenuUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MenuUrlTest extends TestCase
{
    #[DataProvider('safeUrls')]
    public function test_accepts_links_that_are_safe_to_render(string $url): void
    {
        $this->assertTrue(MenuUrl::isSafe($url));
    }

    #[DataProvider('unsafeUrls')]
    public function test_rejects_links_that_could_run_script_or_break_out_of_the_attribute(string $url): void
    {
        $this->assertFalse(MenuUrl::isSafe($url));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function safeUrls(): array
    {
        return [
            'https url' => ['https://example.com/pricing?plan=pro#faq'],
            'http url' => ['http://example.com'],
            'site root' => ['/'],
            'site path' => ['/about/team'],
            'anchor' => ['#contact'],
            'query only' => ['?page=2'],
            'mailto' => ['mailto:hello@example.com'],
            'tel' => ['tel:+1-555-0100'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'javascript scheme' => ['javascript:alert(1)'],
            'mixed-case javascript scheme' => ['JaVaScRiPt:alert(1)'],
            'data scheme' => ['data:text/html,<script>alert(1)</script>'],
            'protocol-relative url' => ['//evil.example.com'],
            'bare domain' => ['example.com'],
            'leading whitespace' => [' https://example.com'],
            'embedded whitespace' => ["/path\twith-tab"],
            'quote breaking out of the attribute' => ['/path"onclick="alert(1)'],
            'malformed https url' => ['https://'],
            'empty string' => [''],
        ];
    }
}
