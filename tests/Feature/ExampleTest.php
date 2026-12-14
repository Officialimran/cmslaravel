<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_home_page_redirects_to_the_admin_login_page(): void
    {
        $this->get('/')->assertRedirect('/admin/login');
    }
}
