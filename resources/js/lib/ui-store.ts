import { useSyncExternalStore } from 'react';
import type { EntityType, Project, Task } from '@/types';

export type LinkSource = { type: EntityType; id: string; title: string };

export type ComposeDraft = {
    mailbox_id?: string;
    to: string[];
    cc: string[];
    bcc: string[];
    subject: string;
    body: string;
    reply_to_id?: string | null;
    forward_id?: string | null;
    project_id?: string | null;
};

/**
 * State of the app-wide overlays, so any component (a context menu, a
 * shortcut, the palette) can open them.
 */
export type UiState = {
    /** linkFrom puts the palette in "Verknüpfen mit …" mode for that entity. */
    palette: { open: boolean; query?: string; linkFrom?: LinkSource };
    shortcuts: boolean;
    datePicker: { tasks: Task[] } | null;
    projectDialog: { project?: Project; parentId?: string | null } | null;
    deleteProject: Project | null;
    newTask: { defaults: Record<string, unknown> } | null;
    folderDialog: { defaults?: { project_id?: string | null; parent_id?: string | null }; folder?: { id: string; name: string } } | null;
    /** The compose dialog: a new mail, reply or forward. */
    compose: ComposeDraft | null;
    /** What C ("Neu im aktuellen Bereich") creates; pages like Docs set it. */
    createHere: (() => void) | null;
    sidebarCollapsed: boolean;
};

let state: UiState = {
    palette: { open: false },
    shortcuts: false,
    datePicker: null,
    projectDialog: null,
    deleteProject: null,
    newTask: null,
    folderDialog: null,
    compose: null,
    createHere: null,
    sidebarCollapsed: false,
};
const listeners = new Set<() => void>();

export function setUi(patch: Partial<UiState>): void {
    state = { ...state, ...patch };
    listeners.forEach((listener) => listener());
}

export function getUi(): UiState {
    return state;
}

export function useUi<T>(select: (state: UiState) => T): T {
    return useSyncExternalStore(
        (listener) => {
            listeners.add(listener);

            return () => listeners.delete(listener);
        },
        () => select(state),
    );
}
