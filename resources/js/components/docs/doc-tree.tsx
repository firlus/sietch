import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useDragSource, useDropZone, type DragData, type DropZone } from '@/lib/dnd';
import { docMenu, docUrl, folderMenu, moveDoc, moveFolder, updateDoc } from '@/lib/docs';
import { projectMenu } from '@/lib/projects';
import type { Doc, DocFolder, DocProjectFolder, DocTreeData } from '@/types';
import { ContextMenu } from '@/ui/menu';
import { cx, Icon, LabelDot } from '@/ui/primitives';

const STORAGE_KEY = 'sietch.docTree.collapsed';

function loadCollapsed(): Set<string> {
    try {
        return new Set(JSON.parse(window.localStorage.getItem(STORAGE_KEY) ?? '[]') as string[]);
    } catch {
        return new Set();
    }
}

/** Collapsed folders, remembered across reloads. */
export function useCollapsedFolders() {
    const [collapsed, setCollapsed] = useState<Set<string>>(loadCollapsed);
    const toggle = (id: string, value?: boolean) => {
        setCollapsed((current) => {
            const next = new Set(current);
            const shouldCollapse = value ?? !next.has(id);
            if (shouldCollapse) {
                next.add(id);
            } else {
                next.delete(id);
            }
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify([...next]));

            return next;
        });
    };

    return { collapsed, toggle };
}

/** One visible row of the tree, in display order (for keyboard navigation). */
export type TreeRow = { kind: 'folder'; folder: DocFolder; depth: number } | { kind: 'doc'; doc: Doc; depth: number } | { kind: 'project'; project: DocProjectFolder; depth: number };

const byPosition = <T extends { position: number }>(a: T, b: T) => a.position - b.position;

/** Root of the docs area: every top-level project as a project folder, no inbox. */
export const ALL_PROJECTS = '*';

/**
 * Visible rows of a project root (or the inbox for null, or every top-level
 * project for ALL_PROJECTS): its folders, its docs, then subproject folders
 * with their own roots.
 */
export function flattenTree(tree: DocTreeData, collapsed: Set<string>, projectId: string | null, depth = 0, parentId: string | null = null): TreeRow[] {
    const rows: TreeRow[] = [];
    tree.folders
        .filter((folder) => folder.parent_id === parentId && (parentId !== null || folder.project_id === projectId))
        .sort(byPosition)
        .forEach((folder) => {
            rows.push({ kind: 'folder', folder, depth });
            if (!collapsed.has(folder.id)) {
                rows.push(...flattenTree(tree, collapsed, projectId, depth + 1, folder.id));
            }
        });
    tree.docs
        .filter((doc) => doc.folder_id === parentId && (parentId !== null || doc.project_id === projectId))
        .sort(byPosition)
        .forEach((doc) => rows.push({ kind: 'doc', doc, depth }));
    if (parentId === null && projectId !== null) {
        const parentProjectId = projectId === ALL_PROJECTS ? null : projectId;
        (tree.projects ?? [])
            .filter((project) => project.parent_project_id === parentProjectId)
            .sort(byPosition)
            .forEach((project) => {
                rows.push({ kind: 'project', project, depth });
                if (!collapsed.has(project.id)) {
                    rows.push(...flattenTree(tree, collapsed, project.project_id, depth + 1));
                }
            });
    }

    return rows;
}

/** Position next to a sibling: halfway to its neighbour on the drop side. */
function siblingPosition<T extends { id: string; position: number }>(siblings: T[], target: T, zone: DropZone, draggedId: string): number {
    const list = siblings.filter((item) => item.id !== draggedId).sort(byPosition);
    const index = list.findIndex((item) => item.id === target.id);
    const neighbour = zone === 'before' ? list[index - 1] : list[index + 1];
    if (!neighbour) {
        return zone === 'before' ? target.position - 1 : target.position + 1;
    }

    return (target.position + neighbour.position) / 2;
}

function isInside(folders: DocFolder[], candidateId: string | null, ancestorId: string): boolean {
    let cursor = candidateId;
    let guard = 0;
    while (cursor && guard++ < 64) {
        if (cursor === ancestorId) {
            return true;
        }
        cursor = folders.find((folder) => folder.id === cursor)?.parent_id ?? null;
    }

    return false;
}

/** Drop handling for the tree; `projectId` is the project whose root the tree shows. */
function dropOn(tree: DocTreeData, projectId: string | null, data: DragData, zone: DropZone, target: TreeRow | 'root'): void {
    if (target !== 'root' && target.kind === 'project') {
        if (data.type === 'doc') {
            moveDoc(data.doc, { project_id: target.project.project_id, folder_id: null });
        } else if (data.type === 'doc_folder') {
            moveFolder(data.folder, { project_id: target.project.project_id, parent_id: null });
        }

        return;
    }
    if (data.type === 'doc') {
        if (target === 'root') {
            moveDoc(data.doc, { project_id: projectId, folder_id: null });
        } else if (target.kind === 'folder' && zone === 'inside') {
            moveDoc(data.doc, { folder_id: target.folder.id });
        } else if (target.kind === 'doc') {
            const siblings = tree.docs.filter((doc) => doc.folder_id === target.doc.folder_id);
            moveDoc(data.doc, { project_id: target.doc.project_id, folder_id: target.doc.folder_id, position: siblingPosition(siblings, target.doc, zone, data.doc.id) });
        } else {
            moveDoc(data.doc, { project_id: target.folder.project_id, folder_id: target.folder.parent_id });
        }

        return;
    }
    if (data.type === 'doc_folder') {
        if (target === 'root') {
            moveFolder(data.folder, { project_id: projectId, parent_id: null });
        } else if (target.kind === 'folder' && zone === 'inside') {
            moveFolder(data.folder, { parent_id: target.folder.id });
        } else if (target.kind === 'folder') {
            const siblings = tree.folders.filter((folder) => folder.parent_id === target.folder.parent_id);
            moveFolder(data.folder, { project_id: target.folder.project_id, parent_id: target.folder.parent_id, position: siblingPosition(siblings, target.folder, zone, data.folder.id) });
        } else {
            moveFolder(data.folder, { project_id: target.doc.project_id, parent_id: target.doc.folder_id });
        }
    }
}

function accepts(tree: DocTreeData, row: TreeRow, data: DragData): boolean {
    if (row.kind === 'project') {
        return data.type === 'doc' || data.type === 'doc_folder';
    }
    if (data.type === 'doc') {
        return row.kind === 'folder' || data.doc.id !== row.doc.id;
    }
    if (data.type === 'doc_folder') {
        const targetFolderId = row.kind === 'folder' ? row.folder.id : row.doc.folder_id;

        return !isInside(tree.folders, targetFolderId, data.folder.id);
    }

    return false;
}

type RowProps = {
    row: TreeRow;
    tree: DocTreeData;
    projectId: string | null;
    collapsed: Set<string>;
    activeDocId?: string | null;
    cursorId?: string | null;
    renaming: boolean;
    onToggle: (folderId: string) => void;
    onOpenDoc?: (doc: Doc) => void;
    onRename: (id: string | null) => void;
};

function RenameInput({ value, onDone }: { value: string; onDone: (next: string | null) => void }) {
    const [text, setText] = useState(value);
    const ref = useRef<HTMLInputElement>(null);
    useEffect(() => {
        ref.current?.focus();
        ref.current?.select();
    }, []);

    return (
        <input
            ref={ref}
            className="sx-doc-tree-input"
            value={text}
            aria-label="Neuer Name"
            onChange={(event) => setText(event.target.value)}
            onBlur={() => onDone(text.trim() || null)}
            onKeyDown={(event) => {
                event.stopPropagation();
                if (event.key === 'Enter') {
                    onDone(text.trim() || null);
                } else if (event.key === 'Escape') {
                    onDone(null);
                }
            }}
        />
    );
}

function ProjectFolderRow({ row, tree, projectId, collapsed, cursorId, onToggle }: RowProps & { row: Extract<TreeRow, { kind: 'project' }> }) {
    const { projects = [] } = usePage().props;
    const project = projects.find((item) => item.id === row.project.project_id);
    const drop = useDropZone(`tree-drop:${row.project.id}`, {
        accepts: (data) => accepts(tree, row, data),
        zones: ['inside'],
        onDrop: (data, zone) => dropOn(tree, projectId, data, zone, row),
    });
    const button = (
        <button
            type="button"
            role="treeitem"
            aria-expanded={!collapsed.has(row.project.id)}
            data-tree-id={row.project.id}
            className={cx('sx-doc-tree-row', 'is-project', cursorId === row.project.id && 'is-cursor', drop.zone && 'is-drop-target')}
            style={{ paddingLeft: 8 + row.depth * 14 }}
            onClick={() => onToggle(row.project.id)}
            onDoubleClick={() => router.visit(`/projects/${row.project.project_id}/docs`)}
            title="Doppelklick öffnet die Docs des Unterprojekts"
        >
            <Icon name={collapsed.has(row.project.id) ? 'chevron-right' : 'chevron-down'} size={12} className="sx-doc-tree-caret" />
            {row.project.emoji ? <span className="sx-doc-tree-emoji">{row.project.emoji}</span> : <LabelDot color={row.project.color} />}
            <span className="sx-doc-tree-label">{row.project.name}</span>
        </button>
    );

    return (
        <div ref={drop.setNodeRef} className="sx-doc-tree-node">
            {project ? <ContextMenu items={() => projectMenu(project)}>{button}</ContextMenu> : button}
        </div>
    );
}

function TreeRowView(props: RowProps) {
    if (props.row.kind === 'project') {
        return <ProjectFolderRow {...props} row={props.row} />;
    }

    return <EntryRow {...props} row={props.row} />;
}

function EntryRow({ row, tree, projectId, collapsed, activeDocId, cursorId, renaming, onToggle, onOpenDoc, onRename }: RowProps & { row: Exclude<TreeRow, { kind: 'project' }> }) {
    const { projects = [], tags = [] } = usePage().props;
    const id = row.kind === 'folder' ? row.folder.id : row.doc.id;
    const label = row.kind === 'folder' ? row.folder.name : row.doc.title;
    const drag = useDragSource(`tree:${id}`, row.kind === 'folder' ? { type: 'doc_folder', folder: row.folder, label } : { type: 'doc', doc: row.doc, label }, renaming);
    const drop = useDropZone(`tree-drop:${id}`, {
        accepts: (data) => accepts(tree, row, data),
        zones: row.kind === 'folder' ? ['before', 'inside', 'after'] : ['before', 'after'],
        onDrop: (data, zone) => dropOn(tree, projectId, data, zone, row),
    });
    const indent = 8 + row.depth * 14;
    const className = cx('sx-doc-tree-row', row.kind === 'doc' && activeDocId === id && 'is-active', cursorId === id && 'is-cursor', drop.zone === 'inside' && 'is-drop-target', drag.isDragging && 'is-dragging');

    const content =
        row.kind === 'folder' ? (
            <>
                <Icon name={collapsed.has(id) ? 'chevron-right' : 'chevron-down'} size={12} className="sx-doc-tree-caret" />
                <Icon name="folder" size={14} />
                <span className="sx-doc-tree-label">{label}</span>
            </>
        ) : (
            <>
                <Icon name="notebook" size={14} />
                {renaming ? (
                    <RenameInput
                        value={label}
                        onDone={(next) => {
                            if (next && next !== label) {
                                updateDoc(row.doc, { title: next });
                            }
                            onRename(null);
                        }}
                    />
                ) : (
                    <span className="sx-doc-tree-label">{label}</span>
                )}
            </>
        );

    return (
        <div ref={drop.setNodeRef} className="sx-doc-tree-node">
            {drop.zone === 'before' && <div className="sx-side-drop-line" style={{ marginLeft: indent }} />}
            <ContextMenu items={() => (row.kind === 'folder' ? folderMenu(row.folder, { projects }) : docMenu(row.doc, { projects, tags, folders: tree.folders, onRename: () => onRename(row.doc.id) }))}>
                {row.kind === 'folder' ? (
                    <button ref={drag.setNodeRef} {...drag.dragProps} type="button" role="treeitem" aria-expanded={!collapsed.has(id)} data-tree-id={id} className={className} style={{ paddingLeft: indent }} onClick={() => onToggle(id)}>
                        {content}
                    </button>
                ) : onOpenDoc ? (
                    <button ref={drag.setNodeRef} {...drag.dragProps} type="button" role="treeitem" data-tree-id={id} className={className} style={{ paddingLeft: indent + 16 }} onClick={() => !renaming && onOpenDoc(row.doc)} onDoubleClick={() => onRename(id)}>
                        {content}
                    </button>
                ) : (
                    <Link ref={drag.setNodeRef} {...drag.dragProps} href={docUrl(row.doc)} role="treeitem" data-tree-id={id} className={className} style={{ paddingLeft: indent + 16 }} prefetch>
                        {content}
                    </Link>
                )}
            </ContextMenu>
            {drop.zone === 'after' && <div className="sx-side-drop-line" style={{ marginLeft: indent }} />}
        </div>
    );
}

type DocTreeProps = {
    tree: DocTreeData;
    projectId: string | null;
    activeDocId?: string | null;
    cursorId?: string | null;
    renamingId?: string | null;
    collapsed: Set<string>;
    onToggle: (folderId: string) => void;
    onOpenDoc?: (doc: Doc) => void;
    onRename?: (id: string | null) => void;
    /** Extra rows after the tree (e.g. subproject folders). */
    extra?: ReactNode;
    empty?: ReactNode;
};

/** Folders before docs, collapsible, draggable, with the doc and folder context menus. */
export function DocTree({ tree, projectId, activeDocId, cursorId, renamingId, collapsed, onToggle, onOpenDoc, onRename, extra, empty }: DocTreeProps) {
    const [localRenaming, setLocalRenaming] = useState<string | null>(null);
    const renaming = renamingId !== undefined ? renamingId : localRenaming;
    const setRenaming = onRename ?? setLocalRenaming;
    const rows = flattenTree(tree, collapsed, projectId);
    const root = useDropZone(`tree-root:${projectId ?? 'inbox'}`, {
        accepts: (data) => projectId !== ALL_PROJECTS && (data.type === 'doc' || data.type === 'doc_folder'),
        zones: ['inside'],
        onDrop: (data, zone) => dropOn(tree, projectId, data, zone, 'root'),
    });

    return (
        <div ref={root.setNodeRef} className={cx('sx-doc-tree', root.zone && 'is-drop-target')} role="tree">
            {rows.length === 0 && !extra && empty}
            {rows.map((row) => (
                <TreeRowView
                    key={treeRowId(row)}
                    row={row}
                    tree={tree}
                    projectId={projectId}
                    collapsed={collapsed}
                    activeDocId={activeDocId}
                    cursorId={cursorId}
                    renaming={renaming === treeRowId(row)}
                    onToggle={onToggle}
                    onOpenDoc={onOpenDoc}
                    onRename={setRenaming}
                />
            ))}
            {extra}
        </div>
    );
}

export function treeRowId(row: TreeRow): string {
    return row.kind === 'folder' ? row.folder.id : row.kind === 'doc' ? row.doc.id : row.project.id;
}
