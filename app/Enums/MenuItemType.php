<?php

namespace App\Enums;

/**
 * What a menu item points at.
 *
 * - Custom:   a URL typed by the admin (external, site-relative, anchor, mailto or tel).
 * - Post / Category: internal content, referenced by id so the link follows slug changes.
 * - Heading:  a label without a link — a dropdown parent or a mega menu column title.
 */
enum MenuItemType: string
{
    case Custom = 'custom';
    case Post = 'post';
    case Category = 'category';
    case Heading = 'heading';

    /**
     * Whether the item links to a record in the database (via `reference_id`).
     */
    public function referencesContent(): bool
    {
        return in_array($this, [self::Post, self::Category], true);
    }
}
