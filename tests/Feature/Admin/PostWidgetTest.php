<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\MediaFile;
use App\Models\Post;
use App\Models\Widget;
use App\Models\WidgetType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Widgets are added to posts from their create / edit form (and the admin API), built from the
 * widget types: the common fields plus each type's custom fields and entries.
 */
class PostWidgetTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        WidgetType::factory()->testimonial()->create(['position' => 1]);
        WidgetType::factory()->faq()->create(['position' => 2]);
    }

    public function test_post_form_offers_the_widget_types_and_shows_the_posts_widgets(): void
    {
        WidgetType::factory()->inactive()->create(['key' => 'retired', 'position' => 3]);
        $post = Post::factory()->create();
        $widget = Widget::factory()->for($post, 'widgetable')->ofType(WidgetType::query()->where('key', 'testimonial')->sole(), ['name' => 'Ada'])->create();

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->get('/admin/posts/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Posts/Form')
                ->has('widgetTypes', 3)
                ->where('widgetTypes.0.key', 'testimonial')
                ->where('widgetTypes.0.common_fields.3.type', 'image')
                ->where('widgetTypes.2.is_active', false));

        $this->get("/admin/posts/{$post->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('post.widgets.0.id', $widget->id)
                ->where('post.widgets.0.type_label', 'Testimonial')
                ->where('post.widgets.0.fields.name', 'Ada')
                ->where('post.widgets.0.fields.rating', 5));
    }

    public function test_widgets_are_saved_from_the_post_form(): void
    {
        $photo = MediaFile::factory()->create();

        $this->actingAs($this->createAdmin(AdminRole::Editor), Admin::WEB_GUARD)
            ->post('/admin/posts', [
                'title' => 'With widgets',
                'body' => '<p>Body</p>',
                'status' => 'inactive',
                'widgets' => json_encode([
                    [
                        'id' => null,
                        'type' => 'testimonial',
                        'title' => '  Kind words ',
                        'content' => '<p>Great <script>alert(1)</script></p>',
                        'image' => $photo->path,
                        'fields' => ['name' => 'Ada', 'designation' => '', 'rating' => 4, 'client_image' => null, 'unknown' => 'dropped'],
                        'items' => [['ignored' => true]],
                    ],
                    [
                        'type' => 'faq',
                        'title' => 'Questions',
                        'content' => '<p></p>',
                        'fields' => [],
                        'items' => [['id' => 'q-1', 'question' => 'Why?', 'answer' => '<p>Because.</p>']],
                    ],
                ]),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/posts');

        $post = Post::query()->where('slug', 'with-widgets')->sole();
        [$testimonial, $faq] = $post->widgets()->get()->all();

        $this->assertSame(['testimonial', 0, 'Kind words', '<p>Great </p>', $photo->path], [$testimonial->type, $testimonial->position, $testimonial->title, $testimonial->content, $testimonial->image_path]);
        $this->assertEquals(['name' => 'Ada', 'designation' => null, 'rating' => 4, 'client_image' => null], $testimonial->fields);
        $this->assertSame([], $testimonial->items);
        $this->assertSame(['faq', 1, null], [$faq->type, $faq->position, $faq->content]);
        $this->assertEquals([['id' => 'q-1', 'question' => 'Why?', 'answer' => '<p>Because.</p>']], $faq->items);
    }

    public function test_saving_updates_reorders_adds_and_removes_widgets(): void
    {
        $post = Post::factory()->create();
        $testimonial = WidgetType::query()->where('key', 'testimonial')->sole();
        $faq = WidgetType::query()->where('key', 'faq')->sole();
        $first = Widget::factory()->for($post, 'widgetable')->ofType($testimonial, ['name' => 'Ada'])->create(['position' => 0]);
        $second = Widget::factory()->for($post, 'widgetable')->ofType($faq)->withQuestions(1)->create(['position' => 1]);
        $removed = Widget::factory()->for($post, 'widgetable')->ofType($testimonial, ['name' => 'Bob'])->create(['position' => 2]);
        $otherPost = Widget::factory()->ofType($testimonial, ['name' => 'Elsewhere'])->create();

        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->putJson("/api/v1/admin/posts/{$post->id}", [
                'title' => $post->title,
                'body' => '<p>Body</p>',
                'status' => 'inactive',
                'widgets' => [
                    ['id' => $second->id, 'type' => 'testimonial', 'title' => 'FAQ', 'items' => $second->items],
                    ['id' => $first->id, 'type' => 'testimonial', 'fields' => ['name' => 'Ada Lovelace']],
                    ['id' => $otherPost->id, 'type' => 'testimonial', 'fields' => ['name' => 'New one']],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(3, 'data.widgets')
            ->assertJsonPath('data.widgets.0.id', $second->id)
            ->assertJsonPath('data.widgets.0.type', 'faq')
            ->assertJsonPath('data.widgets.0.title', 'FAQ')
            ->assertJsonPath('data.widgets.0.items.0.id', $second->items[0]['id'])
            ->assertJsonPath('data.widgets.1.id', $first->id)
            ->assertJsonPath('data.widgets.1.fields.name', 'Ada Lovelace')
            ->assertJsonPath('data.widgets.2.fields.name', 'New one');

        $this->assertModelMissing($removed);
        $this->assertSame('Elsewhere', $otherPost->fresh()->fields['name']);
        $this->assertNotSame($otherPost->id, $post->widgets()->get()->last()->id);

        // Without "widgets" the post's widgets are left as they are; an empty list removes them.
        $this->putJson("/api/v1/admin/posts/{$post->id}", ['title' => $post->title, 'body' => '<p>Body</p>', 'status' => 'inactive'])->assertOk();
        $this->assertSame(3, $post->widgets()->count());

        $this->putJson("/api/v1/admin/posts/{$post->id}", ['title' => $post->title, 'body' => '<p>Body</p>', 'status' => 'inactive', 'widgets' => []])->assertOk();
        $this->assertSame(0, $post->widgets()->count());
    }

    public function test_widgets_are_validated_against_their_type(): void
    {
        WidgetType::factory()->inactive()->create(['key' => 'retired']);
        WidgetType::query()->where('key', 'testimonial')->sole()->update(['required' => ['title', 'image']]);

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->postJson('/api/v1/admin/posts', [
                'title' => 'Invalid widgets',
                'body' => '<p>Body</p>',
                'status' => 'inactive',
                'widgets' => [
                    ['type' => 'retired'],
                    ['type' => 'testimonial', 'image' => 'not/in/library.jpg', 'fields' => ['rating' => 9]],
                    ['type' => 'faq', 'items' => [['question' => 'Empty answer?', 'answer' => '<p></p>']]],
                    ['type' => 'faq', 'items' => []],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'widgets.0.type',
                'widgets.1.title',
                'widgets.1.image',
                'widgets.1.fields.name',
                'widgets.1.fields.rating',
                'widgets.2.items.0.answer',
                'widgets.3.items',
            ])
            ->assertJsonPath('errors', fn (array $errors): bool => str_contains($errors['widgets.1.fields.name'][0], 'name (Testimonial widget 2)'));

        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('widgets', 0);
    }

    public function test_existing_widgets_of_a_deactivated_type_stay_editable(): void
    {
        $post = Post::factory()->create();
        $type = WidgetType::query()->where('key', 'testimonial')->sole();
        $widget = Widget::factory()->for($post, 'widgetable')->ofType($type, ['name' => 'Ada'])->create();
        $type->update(['is_active' => false]);

        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->putJson("/api/v1/admin/posts/{$post->id}", [
                'title' => $post->title,
                'body' => '<p>Body</p>',
                'status' => 'inactive',
                'widgets' => [['id' => $widget->id, 'type' => 'testimonial', 'fields' => ['name' => 'Ada L.']]],
            ])
            ->assertOk()
            ->assertJsonPath('data.widgets.0.fields.name', 'Ada L.');
    }

    public function test_published_posts_include_their_widgets(): void
    {
        $post = Post::factory()->published()->create();
        $faq = WidgetType::query()->where('key', 'faq')->sole();
        Widget::factory()->for($post, 'widgetable')->ofType($faq)->withQuestions(2)->create(['position' => 1, 'title' => 'Questions']);
        Widget::factory()->for($post, 'widgetable')->ofType(WidgetType::query()->where('key', 'testimonial')->sole(), ['name' => 'Ada'])->create(['position' => 0]);

        $this->getJson("/api/v1/posts/{$post->slug}")
            ->assertOk()
            ->assertJsonPath('data.widgets.0.type', 'testimonial')
            ->assertJsonPath('data.widgets.0.fields.name', 'Ada')
            ->assertJsonPath('data.widgets.0.image_url', null)
            ->assertJsonMissingPath('data.widgets.0.image')
            ->assertJsonMissingPath('data.widgets.0.items')
            ->assertJsonPath('data.widgets.1.title', 'Questions')
            ->assertJsonCount(2, 'data.widgets.1.items');

        $this->getJson('/api/v1/posts')
            ->assertOk()
            ->assertJsonMissingPath('data.0.widgets')
            ->assertJsonMissingPath('data.0.category_ids')
            ->assertJsonPath('data.0.author.name', $post->author->name);
    }

    public function test_widget_types_in_use_cannot_be_deleted_and_widgets_go_with_a_permanently_deleted_post(): void
    {
        $post = Post::factory()->create();
        $type = WidgetType::query()->where('key', 'testimonial')->sole();
        $widget = Widget::factory()->for($post, 'widgetable')->ofType($type)->create();

        $this->asAdmin($this->createAdmin())
            ->deleteJson("/api/v1/admin/widget-types/{$type->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'This type is used by 1 widget(s). Remove them from their posts and blogs first, or deactivate the type instead.');

        $post->delete();
        $this->assertModelExists($widget);

        $post->forceDelete();
        $this->assertModelMissing($widget);

        $this->deleteJson("/api/v1/admin/widget-types/{$type->id}")->assertNoContent();
    }
}
