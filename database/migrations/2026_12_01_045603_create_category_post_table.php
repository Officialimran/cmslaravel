<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Replace the single posts.category_id with a many-to-many pivot,
     * carrying each post's existing category over.
     */
    public function up(): void
    {
        Schema::create('category_post', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();

            $table->primary(['post_id', 'category_id']);
        });

        DB::table('category_post')->insertUsing(
            ['post_id', 'category_id'],
            DB::table('posts')->whereNotNull('category_id')->select(['id', 'category_id']),
        );

        Schema::table('posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
    }

    /**
     * Reverse the migrations. Lossy: a post keeps only one of its categories.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('admin_id')->constrained('categories')->nullOnDelete();
        });

        DB::table('posts')->update([
            'category_id' => DB::raw('(select min(category_id) from category_post where category_post.post_id = posts.id)'),
        ]);

        Schema::dropIfExists('category_post');
    }
};
