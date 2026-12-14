import type { MenuItem, MenuItemType } from '@admin/types';

/**
 * The menu builder edits the tree as a flat list in display order where each
 * item carries its `depth` — the same model WordPress uses. An item's children
 * are simply the items that follow it with a greater depth, which makes
 * drag-and-drop a matter of moving a contiguous block and choosing a depth.
 *
 * Every function here is pure: it returns a new list and never mutates its input.
 */
export interface BuilderItem {
    /** Client-side identity; also sent to the server so children can name their parent. */
    key: string;
    /** Database id, or null for an item that has not been saved yet. */
    id: number | null;
    depth: number;
    type: MenuItemType;
    reference_id: number | null;
    reference: { title: string | null; exists: boolean; is_public: boolean } | null;
    label: string;
    url: string;
    target: string;
    rel: string;
    icon: string | null;
    image_path: string | null;
    image_url: string | null;
    description: string;
    badge: string;
    css_class: string;
    style: string;
    visibility: string;
    is_mega: boolean;
    mega_columns: number;
    is_active: boolean;
}

let nextKey = 1;

export function createItem(attributes: Partial<BuilderItem> & Pick<BuilderItem, 'type' | 'label'>): BuilderItem {
    return {
        key: `new-${nextKey++}-${Math.random().toString(36).slice(2, 8)}`,
        id: null,
        depth: 0,
        reference_id: null,
        reference: null,
        url: '',
        target: '_self',
        rel: '',
        icon: null,
        image_path: null,
        image_url: null,
        description: '',
        badge: '',
        css_class: '',
        style: 'link',
        visibility: 'all',
        is_mega: false,
        mega_columns: 4,
        is_active: true,
        ...attributes,
    };
}

/** Stored items (parent_id + position) → flat list in display order with depths. */
export function fromServer(items: MenuItem[]): BuilderItem[] {
    const byParent = new Map<number | null, MenuItem[]>();

    for (const item of items) {
        byParent.set(item.parent_id, [...(byParent.get(item.parent_id) ?? []), item]);
    }

    const flat: BuilderItem[] = [];

    const walk = (parentId: number | null, depth: number): void => {
        const children = [...(byParent.get(parentId) ?? [])].sort((a, b) => a.position - b.position || a.id - b.id);

        for (const item of children) {
            flat.push({
                key: `item-${item.id}`,
                id: item.id,
                depth,
                type: item.type,
                reference_id: item.reference_id,
                reference: item.reference ?? null,
                label: item.label,
                url: item.url ?? '',
                target: item.target,
                rel: item.rel ?? '',
                icon: item.icon,
                image_path: item.image_path,
                image_url: item.image_url,
                description: item.description ?? '',
                badge: item.badge ?? '',
                css_class: item.css_class ?? '',
                style: item.style,
                visibility: item.visibility,
                is_mega: item.is_mega,
                mega_columns: item.mega_columns,
                is_active: item.is_active,
            });
            walk(item.id, depth + 1);
        }
    };

    walk(null, 0);

    return flat;
}

/** Flat list → request payload: depth becomes `parent_key`, empty strings become null. */
export function toPayload(items: BuilderItem[]): Record<string, unknown>[] {
    const keyAtDepth: string[] = [];

    return items.map((item) => {
        keyAtDepth[item.depth] = item.key;

        return {
            id: item.id,
            key: item.key,
            parent_key: item.depth > 0 ? keyAtDepth[item.depth - 1] : null,
            type: item.type,
            reference_id: item.reference_id,
            label: item.label.trim(),
            url: item.type === 'custom' ? item.url.trim() || null : null,
            target: item.target,
            rel: item.rel.trim() || null,
            icon: item.icon,
            image_path: item.image_path,
            description: item.description.trim() || null,
            badge: item.badge.trim() || null,
            css_class: item.css_class.trim() || null,
            style: item.style,
            visibility: item.visibility,
            is_mega: item.depth === 0 && item.is_mega,
            mega_columns: item.mega_columns,
            is_active: item.is_active,
        };
    });
}

/** The item at `index`; the tree functions are only ever called with indexes inside the list. */
function at(items: BuilderItem[], index: number): BuilderItem {
    const item = items[index];

    if (!item) {
        throw new RangeError(`No menu item at index ${index}.`);
    }

    return item;
}

/** Index just past the last descendant of the item at `index`. */
export function blockEnd(items: BuilderItem[], index: number): number {
    let end = index + 1;

    while (end < items.length && at(items, end).depth > at(items, index).depth) {
        end++;
    }

    return end;
}

export function hasChildren(items: BuilderItem[], index: number): boolean {
    return blockEnd(items, index) > index + 1;
}

/** Index of the item's parent, or -1 for a top-level item. */
export function parentIndex(items: BuilderItem[], index: number): number {
    for (let i = index - 1; i >= 0; i--) {
        if (at(items, i).depth < at(items, index).depth) {
            return i;
        }
    }

    return -1;
}

function previousSiblingIndex(items: BuilderItem[], index: number): number {
    for (let i = index - 1; i >= 0; i--) {
        if (at(items, i).depth === at(items, index).depth) {
            return i;
        }

        if (at(items, i).depth < at(items, index).depth) {
            break;
        }
    }

    return -1;
}

function nextSiblingIndex(items: BuilderItem[], index: number): number {
    const end = blockEnd(items, index);

    return end < items.length && at(items, end).depth === at(items, index).depth ? end : -1;
}

function shiftDepth(block: BuilderItem[], delta: number): BuilderItem[] {
    return delta === 0 ? block : block.map((item) => ({ ...item, depth: item.depth + delta }));
}

/**
 * Depths a block may take when dropped at `position` in `rest` (the list
 * without the block): at most one level below the item above it, and no
 * shallower than the item below it — otherwise that item would be adopted.
 */
export function depthRange(rest: BuilderItem[], position: number): { min: number; max: number } {
    const above = rest[position - 1];
    const below = rest[position];

    return { min: below ? below.depth : 0, max: above ? above.depth + 1 : 0 };
}

/**
 * Move the item at `index` (with its descendants) to `position` in the list
 * without it, at the given depth (clamped to what is valid there).
 */
export function moveBlock(items: BuilderItem[], index: number, position: number, depth: number): BuilderItem[] {
    const end = blockEnd(items, index);
    const block = items.slice(index, end);
    const rest = [...items.slice(0, index), ...items.slice(end)];
    const target = Math.max(0, Math.min(rest.length, position));
    const { min, max } = depthRange(rest, target);
    const newDepth = Math.max(min, Math.min(max, depth));

    return [...rest.slice(0, target), ...shiftDepth(block, newDepth - at(items, index).depth), ...rest.slice(target)];
}

export function canMoveUp(items: BuilderItem[], index: number): boolean {
    return previousSiblingIndex(items, index) !== -1;
}

export function canMoveDown(items: BuilderItem[], index: number): boolean {
    return nextSiblingIndex(items, index) !== -1;
}

/** An item can be nested under its previous sibling. */
export function canIndent(items: BuilderItem[], index: number): boolean {
    return previousSiblingIndex(items, index) !== -1;
}

export function canOutdent(items: BuilderItem[], index: number): boolean {
    return at(items, index).depth > 0;
}

/** Swap the item (and its submenu) with the sibling before it. */
export function moveUp(items: BuilderItem[], index: number): BuilderItem[] {
    const previous = previousSiblingIndex(items, index);

    return previous === -1 ? items : moveBlock(items, index, previous, at(items, index).depth);
}

/** Swap the item (and its submenu) with the sibling after it. */
export function moveDown(items: BuilderItem[], index: number): BuilderItem[] {
    const next = nextSiblingIndex(items, index);

    if (next === -1) {
        return items;
    }

    const blockLength = blockEnd(items, index) - index;

    return moveBlock(items, index, blockEnd(items, next) - blockLength, at(items, index).depth);
}

/** Make the item the last child of its previous sibling. */
export function indent(items: BuilderItem[], index: number): BuilderItem[] {
    if (!canIndent(items, index)) {
        return items;
    }

    const end = blockEnd(items, index);

    return [...items.slice(0, index), ...shiftDepth(items.slice(index, end), 1), ...items.slice(end)];
}

/** Move the item out of its parent: it becomes the parent's next sibling. */
export function outdent(items: BuilderItem[], index: number): BuilderItem[] {
    const parent = parentIndex(items, index);

    if (parent === -1) {
        return items;
    }

    const blockLength = blockEnd(items, index) - index;

    return moveBlock(items, index, blockEnd(items, parent) - blockLength, at(items, index).depth - 1);
}

/** Remove one item; its children move up a level and take its place. */
export function removeItem(items: BuilderItem[], index: number): BuilderItem[] {
    const end = blockEnd(items, index);

    return [...items.slice(0, index), ...shiftDepth(items.slice(index + 1, end), -1), ...items.slice(end)];
}
