<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ordered assignment of widgets to content (pages, services, posts, blogs, …).
     */
    public function up(): void
    {
        Schema::create('widget_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('widget_id')->constrained('widgets')->cascadeOnDelete();
            $table->morphs('widgetable');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['widgetable_type', 'widgetable_id', 'widget_id'], 'widget_placements_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('widget_placements');
    }
};
