<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One global website setting (logo path, phone number, social links, …).
 * Read and written through App\Services\SiteOptionService, which defines the available keys.
 */
#[Fillable(['key', 'value'])]
class SiteOption extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
