<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->string('type', 20)->default('custom');
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('label');
            $table->string('url', 2048)->nullable();
            $table->string('target', 10)->default('_self');
            $table->string('rel', 100)->nullable();
            $table->string('icon', 50)->nullable();
            $table->string('image_path')->nullable();
            $table->string('description', 500)->nullable();
            $table->string('badge', 30)->nullable();
            $table->string('css_class')->nullable();
            $table->string('style', 20)->default('link');
            $table->string('visibility', 20)->default('all');
            $table->boolean('is_mega')->default(false);
            $table->unsignedTinyInteger('mega_columns')->default(4);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['menu_id', 'parent_id', 'position']);
            $table->index(['type', 'reference_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
