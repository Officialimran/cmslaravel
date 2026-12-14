<?php

namespace App\Models\Concerns;

use App\Models\Widget;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Content that holds an ordered list of its own widgets.
 *
 * Widgets are kept while the item is soft-deleted (so it can be restored) and removed with it
 * when it is deleted permanently.
 */
trait HasWidgets
{
    public static function bootHasWidgets(): void
    {
        static::deleted(function (self $model): void {
            if (! method_exists($model, 'isForceDeleting') || $model->isForceDeleting()) {
                $model->widgets()->delete();
            }
        });
    }

    /**
     * @return MorphMany<Widget, $this>
     */
    public function widgets(): MorphMany
    {
        return $this->morphMany(Widget::class, 'widgetable')->orderBy('position')->orderBy('id');
    }
}
