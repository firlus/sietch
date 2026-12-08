import { useEffect, useState } from 'react';
import { dueEntries, priorityEntries, projectEntries, statusEntries, tagEntries } from '@/lib/task-actions';
import type { Project, Tag, Task } from '@/types';
import { DropdownMenu, type MenuEntry } from '@/ui/menu';

export type PropertyKind = 'status' | 'priority' | 'due' | 'project' | 'tags';

export type PropertyMenuRequest = { kind: PropertyKind; tasks: Task[]; anchor: DOMRect } | null;

export function propertyItems(kind: PropertyKind, tasks: Task[], projects: Project[], tags: Tag[]): MenuEntry[] {
    switch (kind) {
        case 'status':
            return statusEntries(tasks);
        case 'priority':
            return priorityEntries(tasks);
        case 'due':
            return dueEntries(tasks);
        case 'project':
            return projectEntries(tasks, projects);
        case 'tags':
            return tagEntries(tasks, tags, projects);
    }
}

/**
 * A property menu opened by keyboard (S, P, D, M, L), anchored below the
 * row with the keyboard cursor. Focus returns to the list when it closes.
 */
export function PropertyMenu({ request, onClose, projects, tags }: { request: PropertyMenuRequest; onClose: () => void; projects: Project[]; tags: Tag[] }) {
    const [open, setOpen] = useState(false);

    useEffect(() => setOpen(request !== null), [request]);

    if (!request) {
        return null;
    }

    return (
        <DropdownMenu
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                if (!value) {
                    onClose();
                }
            }}
            items={propertyItems(request.kind, request.tasks, projects, tags)}
            trigger={<span aria-hidden="true" style={{ position: 'fixed', left: request.anchor.left + 96, top: request.anchor.bottom, width: 1, height: 1 }} />}
        />
    );
}
