<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * The Widgets module (widget content and its placements on pages, services, posts and blogs)
     * is removed; only widget types remain. Its permissions (widgets.*) go with it.
     */
    public function up(): void
    {
        Schema::dropIfExists('widget_placements');
        Schema::dropIfExists('widgets');

        DB::table(config('permission.table_names.permissions'))->where('name', 'like', 'widgets.%')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Recreate the (empty) tables. The permissions are restored by RolesAndPermissionsSeeder.
     */
    public function down(): void
    {
        Schema::create('widgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('type', 50)->index();
            $table->string('title')->nullable();
            $table->string('subtitle')->nullable();
            $table->longText('content')->nullable();
            $table->string('image_path')->nullable();
            $table->json('fields')->nullable();
            $table->json('items')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('widget_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('widget_id')->constrained()->cascadeOnDelete();
            $table->morphs('widgetable');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['widgetable_type', 'widgetable_id', 'widget_id']);
        });
    }
};
