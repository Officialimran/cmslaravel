<?php

namespace App\Observers;

use App\Services\NavigationService;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps cached menus in sync with the content they link to: renaming a slug,
 * (un)publishing or deleting a post or category changes what a menu may show.
 */
class NavigationContentObserver
{
    public function __construct(private readonly NavigationService $navigation) {}

    public function saved(Model $model): void
    {
        $this->navigation->flush();
    }

    public function deleted(Model $model): void
    {
        $this->navigation->flush();
    }

    public function restored(Model $model): void
    {
        $this->navigation->flush();
    }
}
