import { ref, type Ref } from 'vue';

/**
 * Drag-and-drop reordering of a list. A row only becomes draggable while its handle is
 * pressed (`handleIndex`), so text inside its inputs can still be selected. Rows swap live
 * as the dragged row passes over them.
 *
 *     <li :draggable="handleIndex === index" @dragstart="onDragStart(index, $event)"
 *         @dragenter.prevent="onDragEnter(index)" @dragover.prevent @drop.prevent @dragend="onDragEnd">
 */
export function useDragReorder<T>(list: Ref<T[]>) {
    const handleIndex = ref<number | null>(null);
    const dragIndex = ref<number | null>(null);

    function move(from: number, to: number): void {
        if (to < 0 || to >= list.value.length || from === to) {
            return;
        }

        const next = [...list.value];
        const [entry] = next.splice(from, 1);
        next.splice(to, 0, entry!);
        list.value = next;
    }

    function onDragStart(index: number, event: DragEvent): void {
        dragIndex.value = index;
        event.dataTransfer?.setData('text/plain', String(index));

        if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move';
        }
    }

    function onDragEnter(index: number): void {
        if (dragIndex.value === null || dragIndex.value === index) {
            return;
        }

        move(dragIndex.value, index);
        dragIndex.value = index;
    }

    function onDragEnd(): void {
        dragIndex.value = null;
        handleIndex.value = null;
    }

    return { handleIndex, dragIndex, move, onDragStart, onDragEnter, onDragEnd };
}
