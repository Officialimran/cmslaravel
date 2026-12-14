<?php

namespace App\Http\Controllers\Admin\Concerns;

use Inertia\Inertia;

/**
 * Flash a one-time toast to the next Inertia page (read client-side from `page.flash.toast`).
 */
trait FlashesToasts
{
    protected function toast(string $message, string $type = 'success'): void
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
    }
}
