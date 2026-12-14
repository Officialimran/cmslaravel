<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Post;
use App\Services\MenuService;
use Illuminate\Database\Seeder;

/**
 * Starter header (with a mega menu) and footer menus so the website has
 * navigation out of the box. Skips menus that already exist, so it is safe to re-run.
 */
class NavigationSeeder extends Seeder
{
    public function run(MenuService $menus): void
    {
        $categories = Category::query()->where('is_active', true)->orderBy('name')->limit(4)->get(['id', 'name']);
        $posts = Post::query()->published()->latest('published_at')->limit(3)->get(['id', 'title']);

        if (Menu::query()->where('slug', 'main-menu')->doesntExist()) {
            $items = [
                ['key' => 'home', 'type' => 'custom', 'label' => 'Home', 'url' => '/', 'icon' => 'home'],
                ['key' => 'explore', 'type' => 'heading', 'label' => 'Explore', 'is_mega' => true, 'mega_columns' => 3],
                ['key' => 'topics', 'parent_key' => 'explore', 'type' => 'heading', 'label' => 'Topics', 'description' => 'Browse posts by category.'],
                ...$categories->map(fn (Category $category): array => [
                    'key' => "category-{$category->id}", 'parent_key' => 'topics', 'type' => 'category',
                    'reference_id' => $category->id, 'label' => $category->name, 'icon' => 'tag',
                ]),
                ['key' => 'latest', 'parent_key' => 'explore', 'type' => 'heading', 'label' => 'Latest posts', 'description' => 'Fresh from the blog.'],
                ...$posts->map(fn (Post $post): array => [
                    'key' => "post-{$post->id}", 'parent_key' => 'latest', 'type' => 'post',
                    'reference_id' => $post->id, 'label' => $post->title,
                ]),
                ['key' => 'resources', 'parent_key' => 'explore', 'type' => 'heading', 'label' => 'Resources'],
                ['key' => 'docs', 'parent_key' => 'resources', 'type' => 'custom', 'label' => 'Documentation', 'url' => 'https://laravel.com/docs', 'target' => '_blank', 'icon' => 'document', 'description' => 'Guides and API reference.'],
                ['key' => 'feed', 'parent_key' => 'resources', 'type' => 'custom', 'label' => 'RSS feed', 'url' => '/feed', 'icon' => 'rss', 'badge' => 'New'],
                ['key' => 'company', 'type' => 'heading', 'label' => 'Company'],
                ['key' => 'about', 'parent_key' => 'company', 'type' => 'custom', 'label' => 'About', 'url' => '/about'],
                ['key' => 'team', 'parent_key' => 'company', 'type' => 'heading', 'label' => 'Team'],
                ['key' => 'careers', 'parent_key' => 'team', 'type' => 'custom', 'label' => 'Careers', 'url' => '/careers', 'badge' => 'Hiring'],
                ['key' => 'press', 'parent_key' => 'team', 'type' => 'custom', 'label' => 'Press', 'url' => '/press'],
                ['key' => 'contact', 'type' => 'custom', 'label' => 'Contact', 'url' => '/contact', 'style' => 'button'],
            ];

            $menus->create(['name' => 'Main menu', 'slug' => 'main-menu', 'locations' => ['header'], 'items' => $items]);
        }

        if (Menu::query()->where('slug', 'footer-menu')->doesntExist()) {
            $menus->create(['name' => 'Footer menu', 'slug' => 'footer-menu', 'locations' => ['footer'], 'items' => [
                ['key' => 'product', 'type' => 'heading', 'label' => 'Product'],
                ['key' => 'features', 'parent_key' => 'product', 'type' => 'custom', 'label' => 'Features', 'url' => '/#features'],
                ['key' => 'pricing', 'parent_key' => 'product', 'type' => 'custom', 'label' => 'Pricing', 'url' => '/pricing'],
                ['key' => 'support', 'type' => 'heading', 'label' => 'Support'],
                ['key' => 'help', 'parent_key' => 'support', 'type' => 'custom', 'label' => 'Help centre', 'url' => '/help'],
                ['key' => 'email', 'parent_key' => 'support', 'type' => 'custom', 'label' => 'Email us', 'url' => 'mailto:hello@example.com', 'icon' => 'envelope'],
            ]]);
        }

        if (Menu::query()->where('slug', 'legal-menu')->doesntExist()) {
            $menus->create(['name' => 'Legal menu', 'slug' => 'legal-menu', 'locations' => ['footer_legal'], 'items' => [
                ['key' => 'privacy', 'type' => 'custom', 'label' => 'Privacy', 'url' => '/privacy'],
                ['key' => 'terms', 'type' => 'custom', 'label' => 'Terms', 'url' => '/terms'],
            ]]);
        }
    }
}
