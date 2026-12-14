<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The single "phone" / "email" site options become "phone_1" / "email_1"
     * (with "phone_2" / "email_2" alongside), keeping any saved value.
     */
    public function up(): void
    {
        $this->renameKey('phone', 'phone_1');
        $this->renameKey('email', 'email_1');
    }

    /**
     * Reverse the migrations. Lossy: "phone_2" and "email_2" are dropped.
     */
    public function down(): void
    {
        DB::table('site_options')->whereIn('key', ['phone_2', 'email_2'])->delete();

        $this->renameKey('phone_1', 'phone');
        $this->renameKey('email_1', 'email');
    }

    private function renameKey(string $from, string $to): void
    {
        if (DB::table('site_options')->where('key', $to)->doesntExist()) {
            DB::table('site_options')->where('key', $from)->update(['key' => $to]);
        }
    }
};
