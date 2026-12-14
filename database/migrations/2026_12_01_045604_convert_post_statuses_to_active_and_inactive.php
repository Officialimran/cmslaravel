<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Posts are now either "active" (was "published") or "inactive" (was "draft" or "archived").
     */
    public function up(): void
    {
        DB::table('posts')->where('status', 'published')->update(['status' => 'active']);
        DB::table('posts')->whereIn('status', ['draft', 'archived'])->update(['status' => 'inactive']);

        Schema::table('posts', function (Blueprint $table) {
            $table->string('status', 20)->default('inactive')->change();
        });
    }

    /**
     * Reverse the migrations. Lossy: every inactive post becomes a draft,
     * including those that were archived.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('status', 20)->default('draft')->change();
        });

        DB::table('posts')->where('status', 'active')->update(['status' => 'published']);
        DB::table('posts')->where('status', 'inactive')->update(['status' => 'draft']);
    }
};
