import type { Widget, WidgetDraft, WidgetField, WidgetTypeDefinition, WidgetValue, WidgetValues } from '@admin/types';

/**
 * A client-side id (e.g. for a field definition being edited). crypto.randomUUID() only exists in secure
 * contexts (https / localhost), so plain-http development hosts fall back to random digits.
 */
export function makeItemId(): string {
    return globalThis.crypto?.randomUUID?.() ?? `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 10)}`;
}

/** The starting value of a field: its configured default, or "empty" for its kind. */
export function fieldDefault(field: WidgetField): WidgetValue {
    if (field.default !== null && field.default !== undefined) {
        return field.default as WidgetValue;
    }

    return field.type === 'boolean' ? false : null;
}

/** Values for the given fields, taken from `current` where present and defaulted otherwise. */
export function valuesFor(fields: WidgetField[], current: WidgetValues = {}): WidgetValues {
    const values: WidgetValues = {};

    for (const field of fields) {
        values[field.key] = field.key in current ? current[field.key] : fieldDefault(field);

        if (field.type === 'image') {
            values[`${field.key}_url`] = current[`${field.key}_url`] ?? null;
        }
    }

    return values;
}

/** A new, empty entry of the type's repeatable entries. */
export function newItem(type: WidgetTypeDefinition): WidgetValues {
    return { id: makeItemId(), ...valuesFor(type.items?.fields ?? []) };
}

/** A short label for an entry: its first filled text field. */
export function itemSummary(type: WidgetTypeDefinition, item: WidgetValues): string {
    const field = type.items?.fields.find((candidate) => ['text', 'textarea'].includes(candidate.type) && typeof item[candidate.key] === 'string' && item[candidate.key] !== '');

    return field ? String(item[field.key]) : '';
}

/** A new widget of the type, its custom fields and entries (the minimum number) at their defaults. */
export function newWidget(type: WidgetTypeDefinition): WidgetDraft {
    return {
        uid: makeItemId(),
        id: null,
        type: type.key,
        title: '',
        subtitle: '',
        content: '',
        image: null,
        image_url: null,
        fields: valuesFor(type.fields),
        items: Array.from({ length: type.items?.min ?? 0 }, () => newItem(type)),
    };
}

/** A saved widget as a draft for the form. */
export function widgetDraft(widget: Widget, type: WidgetTypeDefinition | undefined): WidgetDraft {
    return {
        uid: makeItemId(),
        id: widget.id,
        type: widget.type,
        title: widget.title ?? '',
        subtitle: widget.subtitle ?? '',
        content: widget.content ?? '',
        image: widget.image,
        image_url: widget.image_url,
        fields: valuesFor(type?.fields ?? [], widget.fields),
        items: (widget.items ?? []).map((item) => ({ ...item, id: item.id ?? makeItemId() })),
    };
}
