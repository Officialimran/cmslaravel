<?php

namespace App\Services;

use App\Enums\PageStatus;
use App\Models\Admin;
use App\Models\Page;
use Illuminate\Support\Arr;

/**
 * Page authoring rules.
 *
 * - An active page without a publish date is published "now".
 */
class PageService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Admin $author): Page
    {
        $page = new Page($this->attributes($data));
        $page->author()->associate($author);
        $page->save();

        return $page;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Page $page, array $data): Page
    {
        $page->fill($this->attributes($data, $page))->save();

        return $page;
    }

    /**
     * Soft-delete the page so it can be restored.
     */
    public function delete(Page $page): void
    {
        $page->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?Page $page = null): array
    {
        $attributes = Arr::only($data, ['title', 'slug', 'excerpt', 'status', 'published_at']);

        $hasPublishDate = array_key_exists('published_at', $attributes)
            ? filled($attributes['published_at'])
            : $page?->published_at !== null;

        if (PageStatus::from($attributes['status']) === PageStatus::Active && ! $hasPublishDate) {
            $attributes['published_at'] = now();
        }

        return $attributes;
    }
}
