<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tax_classes', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 30)->unique();
            $table->string('name');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tax_class_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            // Empty country or region means "everywhere"; the most specific match wins.
            $table->char('country', 2)->nullable();
            $table->string('region', 100)->nullable();
            $table->decimal('rate', 8, 4);
            $table->boolean('applies_to_shipping')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tax_class_id', 'country', 'region']);
        });

        // The classes products could already be assigned to (previously a config list).
        $position = 0;

        foreach (config('ecommerce.tax_classes', []) as $slug => $name) {
            DB::table('tax_classes')->insert(['slug' => $slug, 'name' => $name, 'position' => ++$position, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tax_rates');
        Schema::dropIfExists('tax_classes');
    }
};
