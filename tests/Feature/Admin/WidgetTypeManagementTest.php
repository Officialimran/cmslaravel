<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminRole;
use App\Models\Admin;
use App\Models\WidgetType;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Widget types are created in the backend: every type has the four common fields, adds its own
 * custom fields (and optionally repeatable entries), and is exposed through the API.
 */
class WidgetTypeManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'key' => 'team',
            'label' => 'Team',
            'description' => 'People behind the company.',
            'icon' => 'users',
            'required' => ['title'],
            'fields' => [
                ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
                ['key' => 'rating', 'label' => 'Rating', 'type' => 'number', 'default' => '5', 'min' => 1, 'max' => 5],
                ['key' => 'department', 'label' => 'Department', 'type' => 'select', 'default' => 'sales', 'options' => [
                    ['value' => 'support', 'label' => 'Support'],
                    ['value' => 'sales', 'label' => 'Sales'],
                    ['value' => '10', 'label' => 'Numeric value'],
                ]],
            ],
            'items' => ['label' => 'Members', 'singular' => 'Member', 'min' => 1, 'max' => 20, 'fields' => [
                ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true],
                ['key' => 'photo', 'label' => 'Photo', 'type' => 'image'],
                ['key' => 'bio', 'label' => 'Bio', 'type' => 'richtext'],
            ]],
            ...$overrides,
        ];
    }

    public function test_no_widget_types_are_predefined(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('widget_types', 0);
        $this->getJson('/api/v1/widget-types')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_widget_type_is_created_with_a_normalized_schema(): void
    {
        $this->asAdmin($this->createAdmin(AdminRole::Manager))
            ->postJson('/api/v1/admin/widget-types', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.key', 'team')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.required', ['title'])
            ->assertJsonPath('data.fields.0.required', true)
            ->assertJsonPath('data.fields.1.default', 5)
            ->assertJsonPath('data.fields.1.options', [])
            ->assertJsonPath('data.fields.2.options.2', ['value' => '10', 'label' => 'Numeric value'])
            ->assertJsonPath('data.fields.2.min', null)
            ->assertJsonPath('data.items.fields.1.type', 'image')
            ->assertJsonPath('data.items.fields.2.required', false)
            ->assertJsonMissingPath('data.settings');

        $this->getJson('/api/v1/widget-types')->assertOk()->assertJsonPath('data.0.key', 'team');
    }

    public function test_schema_is_validated(): void
    {
        $this->asAdmin($this->createAdmin());

        $this->postJson('/api/v1/admin/widget-types', $this->payload(['key' => 'Bad Key']))->assertJsonValidationErrors('key');

        WidgetType::factory()->create(['key' => 'team']);
        $this->postJson('/api/v1/admin/widget-types', $this->payload())->assertJsonValidationErrors('key');

        $this->postJson('/api/v1/admin/widget-types', $this->payload([
            'key' => 'other',
            'required' => ['title', 'video_url'],
            'fields' => [
                ['key' => 'style', 'label' => 'Style', 'type' => 'select', 'options' => []],
                ['key' => 'style', 'label' => 'Again', 'type' => 'magic'],
            ],
            'items' => ['label' => 'X', 'singular' => 'X', 'min' => 5, 'max' => 2, 'fields' => []],
        ]))->assertJsonValidationErrors(['required.1', 'fields.0.options', 'fields.1.key', 'fields.1.type', 'items.max', 'items.fields']);

        $this->postJson('/api/v1/admin/widget-types', $this->payload([
            'key' => 'other',
            'fields' => [
                ['key' => 'title', 'label' => 'Title', 'type' => 'text'],
                ['key' => 'size', 'label' => 'Size', 'type' => 'number', 'min' => 10, 'max' => 1],
                ['key' => 'mode', 'label' => 'Mode', 'type' => 'select', 'options' => [['value' => 'a', 'label' => 'A'], ['value' => 'a', 'label' => 'B']]],
            ],
            'items' => ['label' => 'X', 'singular' => 'X', 'min' => 0, 'max' => 2, 'fields' => [
                ['key' => 'id', 'label' => 'Id', 'type' => 'text'],
                ['key' => 'logo', 'label' => 'Logo', 'type' => 'image'],
                ['key' => 'logo_url', 'label' => 'Logo link', 'type' => 'url'],
            ]],
        ]))->assertJsonValidationErrors(['fields.0.key', 'fields.1.max', 'fields.2.options', 'items.fields.0.key', 'items.fields.1.key']);
    }

    public function test_key_cannot_change_but_the_schema_can_be_edited(): void
    {
        $type = WidgetType::factory()->faq()->create();
        $definition = $this->asAdmin($this->createAdmin())->getJson("/api/v1/admin/widget-types/{$type->id}")->assertOk()->json('data');

        $this->putJson("/api/v1/admin/widget-types/{$type->id}", [...$definition, 'key' => 'renamed'])->assertJsonValidationErrors('key');

        $definition['required'] = ['title'];
        $definition['fields'][] = ['key' => 'topic', 'label' => 'Topic', 'type' => 'text', 'default' => 'General'];
        $definition['items']['fields'] = [$definition['items']['fields'][0], ['key' => 'category', 'label' => 'Category', 'type' => 'text']];

        $this->putJson("/api/v1/admin/widget-types/{$type->id}", $definition)
            ->assertOk()
            ->assertJsonPath('data.key', 'faq')
            ->assertJsonPath('data.common_fields.0.required', true)
            ->assertJsonPath('data.fields.0.key', 'topic')
            ->assertJsonPath('data.fields.0.default', 'General')
            ->assertJsonPath('data.items.fields.*.key', ['question', 'category']);
    }

    public function test_public_api_exposes_active_types_with_their_common_and_custom_fields(): void
    {
        WidgetType::factory()->testimonial()->create(['required' => ['title']]);
        WidgetType::factory()->inactive()->create(['key' => 'hidden']);

        $this->getJson('/api/v1/widget-types')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.key', 'testimonial')
            ->assertJsonPath('data.0.common_fields.*.key', ['title', 'subtitle', 'content', 'image'])
            ->assertJsonPath('data.0.common_fields.*.type', ['text', 'text', 'richtext', 'image'])
            ->assertJsonPath('data.0.common_fields.*.required', [true, false, false, false])
            ->assertJsonPath('data.0.fields.*.key', ['name', 'designation', 'rating', 'client_image'])
            ->assertJsonPath('data.0.items', null);

        $this->getJson('/api/v1/widget-types/testimonial')->assertOk()->assertJsonPath('data.fields.2.max', 5);
        $this->getJson('/api/v1/widget-types/hidden')->assertNotFound();
        $this->getJson('/api/v1/widget-types/missing')->assertNotFound();
    }

    public function test_widget_types_can_be_deleted(): void
    {
        $type = WidgetType::factory()->create();

        $this->asAdmin($this->createAdmin())->deleteJson("/api/v1/admin/widget-types/{$type->id}")->assertNoContent();
        $this->assertModelMissing($type);
    }

    public function test_widget_types_require_their_permissions(): void
    {
        $type = WidgetType::factory()->create();

        $this->asAdmin($this->createAdmin(AdminRole::Editor))
            ->getJson('/api/v1/admin/widget-types')
            ->assertForbidden();
        $this->deleteJson("/api/v1/admin/widget-types/{$type->id}")->assertForbidden();
    }

    public function test_widget_types_are_managed_through_the_panel(): void
    {
        $manager = $this->createAdmin(AdminRole::Manager);
        WidgetType::factory()->create(['label' => 'Existing']);

        $this->actingAs($manager, Admin::WEB_GUARD)
            ->get('/admin/widget-types')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('WidgetTypes/Index')
                ->has('types', 1)
                ->where('types.0.label', 'Existing'));

        $this->get('/admin/widget-types/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('WidgetTypes/Form')
                ->where('type', null)
                ->where('commonFields', ['title', 'subtitle', 'content', 'image'])
                ->has('fieldTypes', 8));

        $this->post('/admin/widget-types', $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect('/admin/widget-types');

        $type = WidgetType::query()->where('key', 'team')->sole();

        $this->get("/admin/widget-types/{$type->id}/edit")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('type.key', 'team')->where('type.items.singular', 'Member'));

        $this->put("/admin/widget-types/{$type->id}", [...$this->payload(['label' => 'Our team', 'is_active' => false, 'fields' => '']), 'items' => ''])
            ->assertSessionHasNoErrors();

        $type->refresh();
        $this->assertSame('Our team', $type->label);
        $this->assertFalse($type->is_active);
        $this->assertSame([], $type->fields);
        $this->assertNull($type->items);

        $this->delete("/admin/widget-types/{$type->id}")->assertRedirect();
        $this->assertModelMissing($type);
    }
}
