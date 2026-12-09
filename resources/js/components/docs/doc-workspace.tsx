import { router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import { DocBody, DocSidebar, DocTitle, type DocPageData } from '@/components/docs/doc-pane';
import { ALL_PROJECTS, DocTree, flattenTree, treeRowId, useCollapsedFolders, type TreeRow } from '@/components/docs/doc-tree';
import AppLayout from '@/layouts/app-layout';
import { copyText } from '@/lib/clipboard';
import { createDoc, createFolder, docUrl, renameFolder, trashDoc, trashFolder } from '@/lib/docs';
import { startLinking } from '@/lib/link-actions';
import { useShortcuts } from '@/lib/shortcuts';
import { useCreateHere } from '@/lib/use-create-here';
import type { Doc, DocTreeData } from '@/types';
import { EmptyState } from '@/ui/data';
import { ContextMenu } from '@/ui/menu';
import { ViewHeader } from '@/ui/navigation';
import { Button, IconButton } from '@/ui/primitives';
import type { IconName } from '@/ui/icons';

const RELOAD = ['openDoc', 'tree'];

type DocWorkspaceProps = {
    title: string;
    tree: DocTreeData;
    /** Project whose root the tree shows; null = the inbox; ALL_PROJECTS = every project. */
    rootProjectId: string | null;
    openDoc: DocPageData | null;
    /** URL that shows the workspace with this doc open (null = nothing open). */
    docHref: (docId: string | null) => string;
    crumbs: ReactNode[];
    icon?: IconName;
    /** Rendered between the view header and the split (e.g. the project tabs). */
    below?: ReactNode;
    /** Shown instead of a doc when none is open. */
    empty?: ReactNode;
    treeLabel?: string;
    treeEmpty?: ReactNode;
};

/** Folders and project folders that contain the doc, so the tree can unfold its path. */
function ancestorIds(tree: DocTreeData, doc: Pick<Doc, 'folder_id' | 'project_id'>): string[] {
    const ids: string[] = [];
    let folderId = doc.folder_id;
    let guard = 0;
    while (folderId && guard++ < 64) {
        ids.push(folderId);
        folderId = tree.folders.find((folder) => folder.id === folderId)?.parent_id ?? null;
    }
    let project = (tree.projects ?? []).find((item) => item.project_id === doc.project_id);
    while (project && guard++ < 128) {
        ids.push(project.id);
        const parentId = project.parent_project_id;
        project = parentId ? (tree.projects ?? []).find((item) => item.project_id === parentId) : undefined;
    }

    return ids;
}

/**
 * The docs workspace shared by a project's docs tab, the docs area (/docs)
 * and Docs › Eingang: the tree on the left, the open doc in the middle and
 * its properties, links and history on the right.
 */
export function DocWorkspace({ title, tree, rootProjectId, openDoc, docHref, crumbs, icon, below, empty, treeLabel = 'Docs-Baum', treeEmpty }: DocWorkspaceProps) {
    const { collapsed, toggle } = useCollapsedFolders();
    const [cursorId, setCursorId] = useState<string | null>(openDoc?.doc.id ?? null);
    const [renamingId, setRenamingId] = useState<string | null>(null);
    const rows = flattenTree(tree, collapsed, rootProjectId);
    const index = rows.findIndex((row) => treeRowId(row) === cursorId);
    const cursor: TreeRow | undefined = rows[index];
    const openDocId = openDoc?.doc.id ?? null;

    useEffect(() => {
        if (!openDoc) {
            return;
        }
        setCursorId(openDoc.doc.id);
        ancestorIds(tree, openDoc.doc)
            .filter((id) => collapsed.has(id))
            .forEach((id) => toggle(id, false));
        // Unfold only when another doc is opened, not on every tree update.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [openDocId]);

    const openDocument = (doc: Pick<Doc, 'id'> | null) => {
        setCursorId(doc?.id ?? cursorId);
        router.visit(docHref(doc?.id ?? null), { preserveState: true, preserveScroll: true, only: RELOAD });
    };

    const rootProject = rootProjectId === ALL_PROJECTS ? null : rootProjectId;
    const containerFolderId = cursor?.kind === 'folder' ? cursor.folder.id : cursor?.kind === 'doc' ? cursor.doc.folder_id : null;
    const containerProjectId = cursor?.kind === 'project' ? cursor.project.project_id : cursor?.kind === 'folder' ? cursor.folder.project_id : cursor?.kind === 'doc' ? cursor.doc.project_id : rootProject;
    const newDoc = (folderId: string | null = containerFolderId) => createDoc({ project_id: folderId ? undefined : containerProjectId, folder_id: folderId }, (id) => openDocument({ id }));
    const newFolder = () => createFolder(containerFolderId ? { parent_id: containerFolderId } : { project_id: containerProjectId });

    useCreateHere(() => newDoc());

    const move = (delta: number) => {
        if (rows.length) {
            setCursorId(treeRowId(rows[Math.max(0, Math.min(rows.length - 1, (index < 0 ? -1 : index) + delta))]));
        }
    };
    const cursorDoc = cursor?.kind === 'doc' ? cursor.doc : openDoc?.doc;

    useShortcuts([
        { id: 'tree-down', keys: ['j', 'down'], label: 'Cursor nach unten', group: 'Docs-Baum', run: () => move(1) },
        { id: 'tree-up', keys: ['k', 'up'], label: 'Cursor nach oben', group: 'Docs-Baum', run: () => move(-1) },
        {
            id: 'tree-right',
            keys: 'right',
            label: 'Ordner aufklappen',
            group: 'Docs-Baum',
            run: () => {
                if (cursor && cursor.kind !== 'doc') {
                    if (collapsed.has(treeRowId(cursor))) {
                        toggle(treeRowId(cursor), false);
                    } else {
                        move(1);
                    }
                }
            },
        },
        {
            id: 'tree-left',
            keys: 'left',
            label: 'Ordner zuklappen',
            group: 'Docs-Baum',
            run: () => {
                if (cursor && cursor.kind !== 'doc' && !collapsed.has(treeRowId(cursor))) {
                    toggle(treeRowId(cursor), true);
                } else if (cursor && cursor.kind !== 'project') {
                    const parentId = cursor.kind === 'folder' ? cursor.folder.parent_id : cursor.doc.folder_id;
                    if (parentId) {
                        setCursorId(parentId);
                    }
                }
            },
        },
        { id: 'tree-open', keys: 'enter', label: 'Öffnen', group: 'Docs-Baum', run: () => cursor && (cursor.kind === 'doc' ? openDocument(cursor.doc) : toggle(treeRowId(cursor))) },
        { id: 'tree-rename', keys: 'f2', label: 'Umbenennen', group: 'Docs-Baum', run: () => cursor && (cursor.kind === 'folder' ? renameFolder(cursor.folder) : cursor.kind === 'doc' && setRenamingId(cursor.doc.id)) },
        { id: 'tree-link', keys: 'l', label: 'Verknüpfen mit …', group: 'Docs-Baum', run: () => cursorDoc && startLinking({ type: 'doc', id: cursorDoc.id, title: cursorDoc.title }) },
        { id: 'tree-copy-link', keys: 'shift+c', label: 'Link kopieren', group: 'Docs-Baum', run: () => cursorDoc && copyText(new URL(docUrl(cursorDoc), window.location.origin).toString(), 'Link kopiert') },
        {
            id: 'tree-delete',
            keys: ['backspace', 'delete'],
            label: 'In den Papierkorb',
            group: 'Docs-Baum',
            run: () => {
                if (!cursor || cursor.kind === 'project') {
                    return;
                }
                move(1);
                if (cursor.kind === 'folder') {
                    trashFolder(cursor.folder);
                } else {
                    trashDoc(cursor.doc, () => openDocId === cursor.doc.id && openDocument(null));
                }
            },
        },
    ]);

    return (
        <AppLayout title={openDoc ? `${openDoc.doc.title} · ${title}` : title} detail={openDoc ? <DocSidebar key={openDoc.doc.id} data={openDoc} reload={RELOAD} afterTrash={() => openDocument(null)} /> : undefined}>
            <ViewHeader
                icon={icon}
                crumbs={crumbs}
                actions={
                    <>
                        <IconButton icon="folder-plus" label="Neuer Ordner" size="sm" onClick={newFolder} />
                        <Button size="sm" variant="primary" icon="plus" shortcut="C" onClick={() => newDoc()}>
                            Neuer Doc
                        </Button>
                    </>
                }
            />
            {below}
            <div className="sx-docs-split">
                <nav className="sx-docs-tree-col" aria-label={treeLabel}>
                    <ContextMenu
                        items={() => [
                            { label: 'Neuer Doc', icon: 'plus', shortcut: 'C', onSelect: () => newDoc(null) },
                            { label: 'Neuer Ordner', icon: 'folder-plus', onSelect: () => createFolder({ project_id: rootProject }) },
                        ]}
                    >
                        <div className="sx-docs-tree-area">
                            <DocTree
                                tree={tree}
                                projectId={rootProjectId}
                                activeDocId={openDocId}
                                cursorId={cursorId}
                                renamingId={renamingId}
                                collapsed={collapsed}
                                onToggle={(id) => {
                                    setCursorId(id);
                                    toggle(id);
                                }}
                                onOpenDoc={openDocument}
                                onRename={setRenamingId}
                                empty={treeEmpty ?? <p className="sx-docs-hint">Noch keine Docs. C legt einen an, Rechtsklick bietet Ordner.</p>}
                            />
                        </div>
                    </ContextMenu>
                </nav>
                <section className="sx-doc-page">
                    {openDoc ? (
                        <article className="sx-doc-article">
                            <DocTitle doc={openDoc.doc} />
                            <DocBody key={openDoc.doc.id} data={openDoc} reload={RELOAD} />
                        </article>
                    ) : (
                        (empty ?? <EmptyState icon="notebook" title="Wähle einen Doc" description="Oder lege mit C einen neuen an. Docs in Ordnern ziehst du per Drag and Drop um." action="Neuer Doc" shortcut="C" onAction={() => newDoc()} />)
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
