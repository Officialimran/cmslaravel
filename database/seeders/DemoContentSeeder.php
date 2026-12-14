<?php

namespace Database\Seeders;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Models\Admin;
use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample accounts and content for local development. Password for every account is "password".
 */
class DemoContentSeeder extends Seeder
{
    public function run(): void
    {
        $admins = collect([
            AdminRole::Admin->value => 'admin@example.com',
            AdminRole::Manager->value => 'manager@example.com',
            AdminRole::Editor->value => 'editor@example.com',
        ])->map(fn (string $email, string $role) => Admin::factory()
            ->withRole(AdminRole::from($role))
            ->create(['name' => "Demo {$role}", 'email' => $email]));

        User::factory()->withRole(UserRole::Customer)->create(['name' => 'Demo Customer', 'email' => 'customer@example.com']);
        User::factory()->withRole(UserRole::Subscriber)->create(['name' => 'Demo Subscriber', 'email' => 'subscriber@example.com']);
        User::factory(20)->withRole(UserRole::Customer)->create();
        User::factory(10)->withRole(UserRole::Subscriber)->create();

        $categories = Category::factory(5)->create();

        $posts = Post::factory(15)
            ->recycle($admins->values())
            ->published()
            ->create();

        $posts = $posts->concat(
            Post::factory(5)->recycle($admins->values())->create()
        );

        $posts->each(fn (Post $post) => $post->categories()->attach($categories->random(fake()->numberBetween(1, 2))));

        $blogCategories = BlogCategory::factory(5)->create();

        Blog::factory(12)
            ->recycle($admins->values())
            ->published()
            ->sequence(fn () => [
                'is_featured' => fake()->boolean(30),
                'is_trending' => fake()->boolean(30),
                'is_home' => fake()->boolean(40),
            ])
            ->create()
            ->concat(Blog::factory(4)->recycle($admins->values())->create())
            ->each(fn (Blog $blog) => $blog->categories()->attach($blogCategories->random(fake()->numberBetween(1, 3))));
    }
}
