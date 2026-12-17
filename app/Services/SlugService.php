<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SlugService
{
    public function generate(
        string $slug,
        string $model,
        ?int $ignoreId = null
    ): string {

        $originalSlug = Str::slug($slug);

        $newSlug = $originalSlug;

        $count = 1;

        while (true) {

            $query = $model::where('slug', $newSlug);

            if ($ignoreId) {
                $query->where('id', '!=', $ignoreId);
            }

            if (!$query->exists()) {
                break;
            }

            $newSlug = $originalSlug.'-'.$count++;

        }

        return $newSlug;
    }
}