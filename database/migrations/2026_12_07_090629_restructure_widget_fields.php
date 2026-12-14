<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every widget now has the same four common fields (title, subtitle, content, image), and a type
     * adds its own custom fields. The per-type choice of base fields and the video URL field go away;
     * the custom field definitions (widget_types.settings) and values (widgets.settings) become `fields`.
     */
    public function up(): void
    {
        Schema::table('widget_types', function (Blueprint $table) {
            $table->dropColumn('fields');
        });

        Schema::table('widget_types', function (Blueprint $table) {
            $table->renameColumn('settings', 'fields');
        });

        DB::table('widget_types')->orderBy('id')->each(function (object $type): void {
            $required = array_values(array_intersect((array) json_decode((string) $type->required, true), ['title', 'subtitle', 'content', 'image']));

            DB::table('widget_types')->where('id', $type->id)->update(['required' => json_encode($required)]);
        });

        Schema::table('widgets', function (Blueprint $table) {
            $table->dropColumn('video_url');
        });

        Schema::table('widgets', function (Blueprint $table) {
            $table->renameColumn('settings', 'fields');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('widgets', function (Blueprint $table) {
            $table->renameColumn('fields', 'settings');
        });

        Schema::table('widgets', function (Blueprint $table) {
            $table->string('video_url', 2048)->nullable()->after('image_path');
        });

        Schema::table('widget_types', function (Blueprint $table) {
            $table->renameColumn('fields', 'settings');
        });

        Schema::table('widget_types', function (Blueprint $table) {
            $table->json('fields')->nullable()->after('icon');
        });

        DB::table('widget_types')->update(['fields' => json_encode(['title', 'subtitle', 'content', 'image'])]);
    }
};
