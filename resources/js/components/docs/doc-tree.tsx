import { Link, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { docMenu, docUrl, folderMenu } from '@/lib/docs';
import type { Doc, DocFolder, DocTreeData } from '@/types';
import { ContextMenu } from '@/ui/menu';
import { cx, Icon } from '@/ui/primitives';

const STORAGE_KEY = 'sietch.docTree.collapsed';

function loadCollapsed(): Set<string> {
    try {
        return new Set(JSON.parse(window.localStorage.getItem(STORAGE_KEY) ?? '[]') as string[]);
    } catch {
        return new Set();
    }
}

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
export type TreeRow = { kind: 'folder'; folder: DocFolder; depth: number } | { kind: 'doc'; doc: Doc; depth: number } | { kind: 'extra'; id: string; depth: number; node: ReactNode };

export function flattenTree(tree: DocTreeData, collapsed: Set<string>, depth = 0, parentId: string | null = null): TreeRow[] {
    const rows: TreeRow[] = [];
    tree.folders
        .filter((folder) => folder.parent_id === parentId)
        .sort((a, b) => a.position - b.position)
        .forEach((folder) => {
            rows.push({ kind: 'folder', folder, depth });
            if (!collapsed.has(folder.id)) {
                rows.push(...flattenTree(tree, collapsed, depth + 1, folder.id));
            }
        });
    tree.docs
        .filter((doc) => doc.folder_id === parentId)
        .sort((a, b) => a.position - b.position)
        .forEach((doc) => rows.push({ kind: 'doc', doc, depth }));

    return rows;
}

type DocTreeProps = {
    tree: DocTreeData;
    activeDocId?: string | null;
    cursorId?: string | null;
    collapsed: Set<string>;
    onToggle: (folderId: string) => void;
    /** Extra rows after the root folders (e.g. subproject folders). */
    extra?: ReactNode;
    empty?: ReactNode;
};

/** Folders before docs, collapsible, with the doc and folder context menus. */
export function DocTree({ tree, activeDocId, cursorId, collapsed, onToggle, extra, empty }: DocTreeProps) {
    const { projects = [], tags = [] } = usePage().props;
    const rows = flattenTree(tree, collapsed);

    if (rows.length === 0 && !extra) {
        return <>{empty}</>;
    }

    return (
        <div className="sx-doc-tree" role="tree">
            {rows.map((row) =>
                row.kind === 'folder' ? (
                    <ContextMenu key={row.folder.id} items={() => folderMenu(row.folder, { projects })}>
                        <button
                            type="button"
                            role="treeitem"
                            aria-expanded={!collapsed.has(row.folder.id)}
                            data-tree-id={row.folder.id}
                            className={cx('sx-doc-tree-row', cursorId === row.folder.id && 'is-cursor')}
                            style={{ paddingLeft: 8 + row.depth * 14 }}
                            onClick={() => onToggle(row.folder.id)}
                        >
                            <Icon name={collapsed.has(row.folder.id) ? 'chevron-right' : 'chevron-down'} size={12} className="sx-doc-tree-caret" />
                            <Icon name="folder" size={14} />
                            <span className="sx-doc-tree-label">{row.folder.name}</span>
                        </button>
                    </ContextMenu>
                ) : row.kind === 'doc' ? (
                    <ContextMenu key={row.doc.id} items={() => docMenu(row.doc, { projects, tags, folders: tree.folders })}>
                        <Link
                            href={docUrl(row.doc)}
                            role="treeitem"
                            data-tree-id={row.doc.id}
                            className={cx('sx-doc-tree-row', activeDocId === row.doc.id && 'is-active', cursorId === row.doc.id && 'is-cursor')}
                            style={{ paddingLeft: 8 + row.depth * 14 + 16 }}
                            prefetch
                        >
                            <Icon name="notebook" size={14} />
                            <span className="sx-doc-tree-label">{row.doc.title}</span>
                        </Link>
                    </ContextMenu>
                ) : null,
            )}
            {extra}
        </div>
    );
}
