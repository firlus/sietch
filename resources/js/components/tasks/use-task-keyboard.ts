import { startLinking } from '@/lib/link-actions';
import { useShortcuts, type Shortcut } from '@/lib/shortcuts';
import { copyText } from '@/lib/task-actions';
import { completeTasks, deleteTasks, taskUrl, updateTasks } from '@/lib/tasks';
import { PRIORITIES, type Task } from '@/types';
import type { PropertyKind } from './property-menu';

type Options = {
    /** Tasks in visual order (the keyboard cursor walks this list). */
    order: Task[];
    cursorId: string | null;
    setCursorId: (id: string | null) => void;
    selection: Set<string>;
    setSelection: (selection: Set<string>) => void;
    openTask: (task: Task) => void;
    closeTask: () => void;
    isTaskOpen: boolean;
    newTask: () => void;
    openProperty: (kind: PropertyKind, tasks: Task[]) => void;
    /** Board only: move the cursor to the neighbouring column. */
    moveColumn?: (direction: -1 | 1) => void;
    enabled?: boolean;
};

/**
 * Keyboard model for every task list and board (design system: "Tastatur › Listen").
 * One cursor per list; actions apply to the selection, or to the cursor row.
 */
export function useTaskKeyboard(options: Options): void {
    const { order, cursorId, setCursorId, selection, setSelection } = options;
    const index = order.findIndex((task) => task.id === cursorId);
    const cursorTask = index >= 0 ? order[index] : undefined;
    const targets = (): Task[] => (selection.size ? order.filter((task) => selection.has(task.id)) : cursorTask ? [cursorTask] : []).filter((task) => !task.id.startsWith('draft-'));

    const move = (delta: number, extend = false) => {
        if (order.length === 0) {
            return;
        }
        const next = order[Math.max(0, Math.min(order.length - 1, (index < 0 ? -1 : index) + delta))];
        if (extend && cursorTask) {
            setSelection(new Set([...selection, cursorTask.id, next.id]));
        }
        setCursorId(next.id);
        if (options.isTaskOpen) {
            options.openTask(next);
        }
        document.querySelector(`[data-task-id="${next.id}"]`)?.scrollIntoView({ block: 'nearest' });
    };

    const property = (kind: PropertyKind) => () => {
        const tasks = targets();
        if (tasks.length) {
            options.openProperty(kind, tasks);
        }
    };

    const group = 'Liste';
    const shortcuts: Shortcut[] = [
        { id: 'list-down', keys: ['j', 'down'], label: 'Cursor nach unten', group, run: () => move(1) },
        { id: 'list-up', keys: ['k', 'up'], label: 'Cursor nach oben', group, run: () => move(-1) },
        { id: 'list-extend-down', keys: ['shift+j', 'shift+down'], label: 'Auswahl nach unten erweitern', group, run: () => move(1, true) },
        { id: 'list-extend-up', keys: ['shift+k', 'shift+up'], label: 'Auswahl nach oben erweitern', group, run: () => move(-1, true) },
        { id: 'list-home', keys: 'home', label: 'Zum Anfang', group, run: () => move(-order.length) },
        { id: 'list-end', keys: 'end', label: 'Zum Ende', group, run: () => move(order.length) },
        {
            id: 'list-select',
            keys: 'x',
            label: 'Aus- oder abwählen',
            group,
            run: () => {
                if (!cursorTask) {
                    return;
                }
                const next = new Set(selection);
                next.has(cursorTask.id) ? next.delete(cursorTask.id) : next.add(cursorTask.id);
                setSelection(next);
            },
        },
        { id: 'list-select-all', keys: 'mod+a', label: 'Alle auswählen', group, run: () => setSelection(new Set(order.map((task) => task.id))) },
        { id: 'list-open', keys: ['enter', 'mod+enter'], label: 'Öffnen', group, run: () => cursorTask && options.openTask(cursorTask) },
        {
            id: 'list-escape',
            keys: 'esc',
            label: 'Auswahl aufheben, schließen',
            group,
            run: () => {
                if (selection.size) {
                    setSelection(new Set());
                } else if (options.isTaskOpen) {
                    options.closeTask();
                }
            },
        },
        { id: 'list-complete', keys: 'e', label: 'Erledigen', group: 'Aufgabe', run: () => completeTasks(targets()) },
        { id: 'list-delete', keys: ['backspace', 'delete'], label: 'In den Papierkorb', group: 'Aufgabe', run: () => {
            const tasks = targets();
            if (!tasks.length) {
                return;
            }
            const after = order.slice(index + 1).find((task) => !tasks.includes(task)) ?? order.slice(0, index).reverse().find((task) => !tasks.includes(task));
            deleteTasks(tasks);
            setSelection(new Set());
            setCursorId(after?.id ?? null);
        } },
        { id: 'list-status', keys: 's', label: 'Status', group: 'Aufgabe', run: property('status') },
        { id: 'list-priority', keys: 'p', label: 'Priorität', group: 'Aufgabe', run: property('priority') },
        { id: 'list-due', keys: 'd', label: 'Fälligkeit', group: 'Aufgabe', run: property('due') },
        { id: 'list-project', keys: 'm', label: 'In Projekt verschieben', group: 'Aufgabe', run: property('project') },
        { id: 'list-link', keys: 'l', label: 'Verknüpfen mit …', group: 'Aufgabe', run: () => {
            const [task] = targets();
            if (task) {
                startLinking({ type: 'task', id: task.id, title: task.title });
            }
        } },
        { id: 'list-tags', keys: 'shift+l', label: 'Labels', group: 'Aufgabe', run: property('tags') },
        ...['1', '2', '3', '4', '0'].map((key) => ({
            id: `list-priority-${key}`,
            keys: key,
            label: key === '0' ? 'Priorität entfernen' : `Priorität ${key} (Dringend bis Niedrig)`,
            group: 'Aufgabe',
            hidden: key !== '1' && key !== '0',
            run: () => updateTasks(targets(), { priority: key === '0' ? 'none' : PRIORITIES[Number(key) - 1] }),
        })),
        { id: 'list-copy-link', keys: 'shift+c', label: 'Link kopieren', group: 'Aufgabe', run: () => cursorTask && copyText(taskUrl(cursorTask.key), 'Link kopiert') },
        {
            id: 'list-menu',
            keys: '.',
            label: 'Kontextmenü',
            group,
            run: () => {
                const row = cursorTask && document.querySelector(`[data-task-id="${cursorTask.id}"]`);
                if (row) {
                    const rect = row.getBoundingClientRect();
                    row.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, clientX: rect.left + 120, clientY: rect.bottom }));
                }
            },
        },
        { id: 'list-new', keys: 'c', label: 'Neue Aufgabe hier', group: 'Aufgabe', run: options.newTask },
        ...(options.moveColumn
            ? [
                  { id: 'board-left', keys: 'left', label: 'Spalte links', group: 'Board', run: () => options.moveColumn?.(-1) },
                  { id: 'board-right', keys: 'right', label: 'Spalte rechts', group: 'Board', run: () => options.moveColumn?.(1) },
              ]
            : []),
    ];

    useShortcuts(shortcuts, options.enabled ?? true);
}
