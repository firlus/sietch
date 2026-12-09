import { router } from '@inertiajs/react';
import { copyText } from '@/lib/clipboard';
import { startLinking } from '@/lib/link-actions';
import { lineageOf, projectPickerEntries } from '@/lib/task-actions';
import { setUi } from '@/lib/ui-store';
import { pushUndo } from '@/lib/undo';
import type { Doc, DocFolder, Project, Tag } from '@/types';
import type { MenuEntry } from '@/ui/menu';
import { toast } from '@/ui/overlays';
import { LabelDot } from '@/ui/primitives';

/**
 * Every doc and folder action, defined once and used by context menus,
 * "…" menus, shortcuts and the palette (design system: Aktions-Registry).
 */
const options = { preserveScroll: true, preserveState: true, async: true, showProgress: false } as const;

export function docUrl(doc: Pick<Doc, 'id'>): string {
    return `/docs/${doc.id}`;
}

/** New doc "Ohne Titel": opens its page, or hands the new ID to `onCreated` (e.g. to open it in a pane). */
export function createDoc(defaults: { project_id?: string | null; folder_id?: string | null; title?: string } = {}, onCreated?: (id: string) => void): void {
    if (!onCreated) {
        router.post('/docs', { title: 'Ohne Titel', ...defaults, open: true });

        return;
    }
    router.post('/docs', { title: 'Ohne Titel', ...defaults }, {
        ...options,
        onSuccess: (page) => {
            const id = (page.flash as { created?: string } | undefined)?.created;
            if (id) {
                onCreated(id);
            }
        },
    });
}

export function updateDoc(doc: Pick<Doc, 'id'>, changes: Partial<Pick<Doc, 'title' | 'body' | 'project_id' | 'folder_id' | 'position' | 'tag_ids'>>, extra: { only?: string[] } = {}): void {
    router.patch(`/docs/${doc.id}`, changes, { ...options, ...extra });
}

export function trashDoc(doc: Pick<Doc, 'id' | 'title'>, after?: () => void): void {
    const restore = () => router.post(`/docs/${doc.id}/restore`, {}, options);
    const remove = () => router.delete(`/docs/${doc.id}`, { ...options, onSuccess: () => after?.() });
    remove();
    pushUndo({ label: 'Löschen', undo: restore, redo: remove });
    toast({ title: `„${doc.title}“ in den Papierkorb gelegt`, description: 'Liegt 30 Tage im Papierkorb (G X).', icon: 'trash-2', action: 'Rückgängig', actionShortcut: 'mod+z', onAction: restore });
}

export function duplicateDoc(doc: Pick<Doc, 'id'>): void {
    router.post(`/docs/${doc.id}/duplicate`, {}, options);
}

type DocPlacement = Partial<Pick<Doc, 'project_id' | 'folder_id' | 'position'>>;
type FolderPlacement = Partial<Pick<DocFolder, 'project_id' | 'parent_id' | 'position'>>;

/** Move a doc (folder, project, order) with undo. */
export function moveDoc(doc: Doc, changes: DocPlacement): void {
    const before: DocPlacement = { project_id: doc.project_id, folder_id: doc.folder_id, position: doc.position };
    const run = () => updateDoc(doc, changes);
    run();
    pushUndo({ label: 'Verschieben', undo: () => updateDoc(doc, before), redo: run });
}

/** Move a folder with its content (parent, project, order) with undo. */
export function moveFolder(folder: DocFolder, changes: FolderPlacement): void {
    const before: FolderPlacement = { project_id: folder.project_id, parent_id: folder.parent_id, position: folder.position };
    const run = () => updateFolder(folder, changes);
    run();
    pushUndo({ label: 'Verschieben', undo: () => updateFolder(folder, before), redo: run });
}

/** Opens the folder dialog; it posts to /doc-folders. */
export function createFolder(defaults: { project_id?: string | null; parent_id?: string | null }): void {
    setUi({ folderDialog: { defaults } });
}

export function renameFolder(folder: Pick<DocFolder, 'id' | 'name'>): void {
    setUi({ folderDialog: { folder } });
}

export function updateFolder(folder: Pick<DocFolder, 'id'>, changes: Partial<Pick<DocFolder, 'name' | 'project_id' | 'parent_id' | 'position'>>): void {
    router.patch(`/doc-folders/${folder.id}`, changes, options);
}

export function trashFolder(folder: Pick<DocFolder, 'id' | 'name'>): void {
    const restore = () => router.post(`/doc-folders/${folder.id}/restore`, {}, options);
    const remove = () => router.delete(`/doc-folders/${folder.id}`, options);
    remove();
    pushUndo({ label: 'Löschen', undo: restore, redo: remove });
    toast({ title: `Ordner „${folder.name}“ in den Papierkorb gelegt`, description: 'Liegt 30 Tage im Papierkorb (G X).', icon: 'trash-2', action: 'Rückgängig', actionShortcut: 'mod+z', onAction: restore });
}

/** Folder picker: the root of the doc's project plus all its folders, indented. */
export function folderEntries(folders: DocFolder[], current: string | null, onPick: (folderId: string | null) => void): MenuEntry[] {
    const entries: MenuEntry[] = [{ label: 'Kein Ordner', icon: 'notebook', checked: current === null ? true : undefined, onSelect: () => onPick(null) }];
    const walk = (parentId: string | null, depth: number) => {
        folders
            .filter((folder) => folder.parent_id === parentId)
            .sort((a, b) => a.position - b.position)
            .forEach((folder) => {
                entries.push({ label: `${' '.repeat(depth)}${folder.name}`, icon: 'folder', checked: current === folder.id ? true : undefined, onSelect: () => onPick(folder.id) });
                walk(folder.id, depth + 1);
            });
    };
    walk(null, 0);

    return entries;
}

export function docTagEntries(doc: Pick<Doc, 'id' | 'tag_ids' | 'project_id'>, tags: Tag[], projects: Project[]): MenuEntry[] {
    const lineage = lineageOf(doc.project_id, projects);
    const usable = tags.filter((tag) => tag.project_id === null || lineage.includes(tag.project_id));
    if (usable.length === 0) {
        return [{ label: 'Labels verwalten…', icon: 'tag', onSelect: () => router.visit('/tags') }];
    }

    return [
        ...usable.map((tag) => {
            const has = doc.tag_ids.includes(tag.id);

            return {
                label: tag.name,
                lead: <LabelDot color={tag.color} />,
                checked: has,
                onSelect: () => updateDoc(doc, { tag_ids: has ? doc.tag_ids.filter((id) => id !== tag.id) : [...doc.tag_ids, tag.id] }),
            };
        }),
        { type: 'separator' as const },
        { label: 'Labels verwalten…', icon: 'tag' as const, onSelect: () => router.visit('/tags') },
    ];
}

type DocMenuContext = { projects: Project[]; tags: Tag[]; folders?: DocFolder[]; onRename?: () => void; afterTrash?: () => void };

/** Context and "…" menu of a doc, in design-system order. */
export function docMenu(doc: Doc, context: DocMenuContext): MenuEntry[] {
    return [
        { type: 'label', label: doc.title },
        { label: 'Öffnen', icon: 'arrow-up-right', shortcut: 'enter', onSelect: () => router.visit(docUrl(doc)) },
        ...(context.onRename ? [{ label: 'Umbenennen', icon: 'pencil' as const, shortcut: 'F2', onSelect: context.onRename }] : []),
        { type: 'separator' },
        { label: 'Projekt', icon: 'folder-kanban', shortcut: 'M', items: projectPickerEntries(context.projects, doc.project_id, (projectId) => updateDoc(doc, { project_id: projectId })) },
        ...(context.folders ? [{ label: 'Ordner', icon: 'folder' as const, items: folderEntries(context.folders, doc.folder_id, (folderId) => updateDoc(doc, { folder_id: folderId })) }] : []),
        { label: 'Labels', icon: 'tag', shortcut: 'shift+L', items: docTagEntries(doc, context.tags, context.projects) },
        { type: 'separator' },
        { label: 'Verknüpfen mit …', icon: 'link', shortcut: 'L', onSelect: () => startLinking({ type: 'doc', id: doc.id, title: doc.title }) },
        { label: 'Duplizieren', icon: 'copy', onSelect: () => duplicateDoc(doc) },
        { label: 'Link kopieren', icon: 'link', shortcut: 'shift+C', onSelect: () => copyText(new URL(docUrl(doc), window.location.origin).toString(), 'Link kopiert') },
        { type: 'separator' },
        { label: 'In den Papierkorb', icon: 'trash-2', shortcut: 'backspace', danger: true, onSelect: () => trashDoc(doc, context.afterTrash) },
    ];
}

type FolderMenuContext = { projects: Project[] };

export function folderMenu(folder: DocFolder, context: FolderMenuContext): MenuEntry[] {
    return [
        { type: 'label', label: folder.name },
        { label: 'Neues Doc', icon: 'plus', shortcut: 'C', onSelect: () => createDoc({ folder_id: folder.id }) },
        { label: 'Neuer Ordner', icon: 'folder-plus', onSelect: () => createFolder({ parent_id: folder.id }) },
        { type: 'separator' },
        { label: 'Umbenennen', icon: 'pencil', shortcut: 'F2', onSelect: () => renameFolder(folder) },
        { label: 'Projekt', icon: 'folder-kanban', shortcut: 'M', items: projectPickerEntries(context.projects, folder.project_id, (projectId) => updateFolder(folder, { project_id: projectId })) },
        { type: 'separator' },
        { label: 'In den Papierkorb', icon: 'trash-2', shortcut: 'backspace', danger: true, onSelect: () => trashFolder(folder) },
    ];
}
