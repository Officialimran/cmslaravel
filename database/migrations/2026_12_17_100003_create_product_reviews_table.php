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
        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author_name');
            $table->string('author_email')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->string('title', 150)->nullable();
            $table->text('body');
            $table->string('status', 20);
            $table->boolean('is_verified_purchase')->default(false);
            $table->text('reply')->nullable();
            $table->foreignId('reply_admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            // One review per customer per product.
            $table->unique(['product_id', 'user_id']);
            $table->index(['product_id', 'status']);
            $table->index('status');
        });

        Schema::table('products', function (Blueprint $table) {
            // Cached from approved reviews.
            $table->decimal('rating_average', 3, 2)->default(0)->after('stock_status');
            $table->unsignedInteger('rating_count')->default(0)->after('rating_average');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['rating_average', 'rating_count']);
        });

        Schema::dropIfExists('product_reviews');
    }
};
