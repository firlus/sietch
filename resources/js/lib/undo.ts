import { toast } from '@/ui/overlays';

/**
 * Global undo/redo for this session (design system: "Rückgängig statt
 * Rückfrage"). Every mutation registers its inverse; mod+z and
 * mod+shift+z work across views, 50 entries deep.
 */
type UndoEntry = {
    label: string;
    undo: () => void;
    redo: () => void;
};

const LIMIT = 50;
let undoStack: UndoEntry[] = [];
let redoStack: UndoEntry[] = [];

export function pushUndo(entry: UndoEntry): void {
    undoStack = [...undoStack.slice(-(LIMIT - 1)), entry];
    redoStack = [];
}

export function undo(): void {
    const entry = undoStack.pop();
    if (!entry) {
        toast({ title: 'Nichts rückgängig zu machen', tone: 'neutral', icon: 'undo' });

        return;
    }
    entry.undo();
    redoStack.push(entry);
    toast({ title: `${entry.label} rückgängig gemacht`, tone: 'neutral', icon: 'undo' });
}

export function redo(): void {
    const entry = redoStack.pop();
    if (!entry) {
        return;
    }
    entry.redo();
    undoStack.push(entry);
    toast({ title: `${entry.label} wiederholt`, tone: 'neutral' });
}
