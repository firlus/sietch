import { DndContext, DragOverlay, PointerSensor, useDraggable, useDroppable, useSensor, useSensors, type DragEndEvent, type DragMoveEvent, type DragStartEvent } from '@dnd-kit/core';
import type { MailThread } from './mails';
import { useState, useSyncExternalStore, type ReactNode } from 'react';
import { Icon } from '@/ui/primitives';
import type { IconName } from '@/ui/icons';
import type { Doc, DocFolder, Task } from '@/types';

/**
 * One drag-and-drop context for the whole workspace. Sources describe what
 * is dragged; drop zones decide whether they accept it and handle the drop.
 * Zones: "before"/"after" (reorder as sibling) and "inside" (nest / move into).
 */
export type DragData =
    | { type: 'task'; tasks: Task[]; label: string }
    | { type: 'project'; id: string; label: string }
    | { type: 'doc'; doc: Doc; label: string }
    | { type: 'doc_folder'; folder: DocFolder; label: string }
    | { type: 'mailbox_rule'; id: string; label: string }
    | { type: 'mail'; threads: MailThread[]; label: string };

export type DropZone = 'before' | 'inside' | 'after';

type ZoneSpec = {
    accepts: (data: DragData) => boolean;
    zones: DropZone[];
    onDrop: (data: DragData, zone: DropZone) => void;
};

let hover: { id: string; zone: DropZone } | null = null;
const listeners = new Set<() => void>();
const setHover = (next: typeof hover) => {
    if (next?.id === hover?.id && next?.zone === hover?.zone) {
        return;
    }
    hover = next;
    listeners.forEach((listener) => listener());
};

function zoneFor(event: DragMoveEvent | DragEndEvent): DropZone | null {
    const { over, active } = event;
    if (!over) {
        return null;
    }
    const spec = over.data.current as ZoneSpec | undefined;
    const data = active.data.current as DragData | undefined;
    if (!spec || !data || !spec.accepts(data)) {
        return null;
    }
    const translated = active.rect.current.translated;
    const centerY = translated ? translated.top + translated.height / 2 : over.rect.top;
    const ratio = (centerY - over.rect.top) / over.rect.height;

    if (spec.zones.length === 1) {
        return spec.zones[0];
    }
    if (spec.zones.includes('inside') && (!spec.zones.includes('before') || (ratio > 0.25 && ratio < 0.75))) {
        return 'inside';
    }

    return ratio < 0.5 ? 'before' : 'after';
}

export function DndProvider({ children }: { children: ReactNode }) {
    const sensors = useSensors(useSensor(PointerSensor, { activationConstraint: { distance: 6 } }));
    const [active, setActive] = useState<DragData | null>(null);

    const onDragStart = (event: DragStartEvent) => setActive((event.active.data.current as DragData) ?? null);
    const onDragMove = (event: DragMoveEvent) => {
        const zone = zoneFor(event);
        setHover(zone && event.over ? { id: String(event.over.id), zone } : null);
    };
    const onDragEnd = (event: DragEndEvent) => {
        const zone = zoneFor(event);
        const spec = event.over?.data.current as ZoneSpec | undefined;
        const data = event.active.data.current as DragData | undefined;
        setHover(null);
        setActive(null);
        if (zone && spec && data) {
            spec.onDrop(data, zone);
        }
    };

    const icon: IconName = active?.type === 'project' ? 'folder-kanban' : active?.type === 'doc' ? 'notebook' : active?.type === 'doc_folder' ? 'folder' : active?.type === 'mailbox_rule' ? 'list-filter' : active?.type === 'mail' ? 'mail' : 'circle-check';

    return (
        <DndContext sensors={sensors} onDragStart={onDragStart} onDragMove={onDragMove} onDragEnd={onDragEnd} onDragCancel={() => { setHover(null); setActive(null); }}>
            {children}
            <DragOverlay dropAnimation={null}>
                {active && (
                    <div className="sx-drag-chip">
                        <Icon name={icon} size={14} />
                        <span>{active.label}</span>
                    </div>
                )}
            </DragOverlay>
        </DndContext>
    );
}

export function useDropZone(id: string, spec: ZoneSpec) {
    const { setNodeRef } = useDroppable({ id, data: spec });
    const zone = useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        () => (hover?.id === id ? hover.zone : null),
    );

    return { setNodeRef, zone };
}

export function useDragSource(id: string, data: DragData, disabled = false) {
    const { setNodeRef, attributes, listeners: dragListeners, isDragging } = useDraggable({ id, data, disabled });

    return { setNodeRef, dragProps: { ...attributes, ...dragListeners, tabIndex: undefined, role: undefined }, isDragging };
}
