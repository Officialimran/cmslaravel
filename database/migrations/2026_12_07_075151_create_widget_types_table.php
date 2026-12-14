<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Widget types, managed in the admin panel. Each row is a schema: the base widget fields
     * the type uses, its settings fields, and the fields of its repeatable items.
     * Widgets reference a type by its (immutable) `key`.
     */
    public function up(): void
    {
        Schema::create('widget_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('label', 100);
            $table->string('description', 500)->nullable();
            $table->string('icon', 50)->default('squares');
            $table->json('fields');
            $table->json('required');
            $table->json('settings');
            $table->json('items')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('widget_types');
    }
};
