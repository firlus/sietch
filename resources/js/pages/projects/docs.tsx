import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DocBody, DocSidebar, DocTitle, type DocPageData } from '@/components/docs/doc-pane';
import { DocTree, flattenTree, treeRowId, useCollapsedFolders, type TreeRow } from '@/components/docs/doc-tree';
import AppLayout from '@/layouts/app-layout';
import { copyText } from '@/lib/clipboard';
import { createDoc, createFolder, docUrl, renameFolder, trashDoc, trashFolder } from '@/lib/docs';
import { projectMenu, setSubprojectDocs } from '@/lib/projects';
import { useShortcuts } from '@/lib/shortcuts';
import { useCreateHere } from '@/lib/use-create-here';
import type { Doc, DocTreeData, Project } from '@/types';
import { EmptyState } from '@/ui/data';
import { ContextMenu, DropdownMenu } from '@/ui/menu';
import { Tabs, ViewHeader } from '@/ui/navigation';
import { Button, IconButton, LabelDot } from '@/ui/primitives';

type ProjectDocsProps = {
    project: Project;
    breadcrumbs: Array<{ id: string; name: string; emoji: string | null; color: string }>;
    tree: DocTreeData;
    openDoc: DocPageData | null;
};

const RELOAD = ['openDoc', 'tree'];

/** Project tab "Docs": folder tree on the left, the open doc next to it. */
export default function ProjectDocs({ project, breadcrumbs, tree, openDoc }: ProjectDocsProps) {
    const { projects = [] } = usePage().props;
    const hasSubprojects = projects.some((item) => item.parent_id === project.id);
    const { collapsed, toggle } = useCollapsedFolders();
    const [cursorId, setCursorId] = useState<string | null>(openDoc?.doc.id ?? null);
    const [renamingId, setRenamingId] = useState<string | null>(null);
    const rows = flattenTree(tree, collapsed, project.id);
    const index = rows.findIndex((row) => rowId(row) === cursorId);
    const cursor: TreeRow | undefined = rows[index];
    const base = `/projects/${project.id}/docs`;

    const openDocument = (doc: Pick<Doc, 'id'> | null) => {
        setCursorId(doc?.id ?? cursorId);
        router.visit(doc ? `${base}?doc=${doc.id}` : base, { preserveState: true, preserveScroll: true, only: ['openDoc', 'tree'] });
    };
    const containerFolderId = cursor?.kind === 'folder' ? cursor.folder.id : cursor?.kind === 'doc' ? cursor.doc.folder_id : null;
    const containerProjectId = cursor?.kind === 'project' ? cursor.project.project_id : cursor?.kind === 'folder' ? cursor.folder.project_id : cursor?.kind === 'doc' ? cursor.doc.project_id : project.id;
    const newDoc = (folderId: string | null = containerFolderId) => createDoc({ project_id: folderId ? undefined : containerProjectId, folder_id: folderId }, (id) => openDocument({ id }));

    useCreateHere(() => newDoc());

    const move = (delta: number) => {
        if (rows.length) {
            setCursorId(rowId(rows[Math.max(0, Math.min(rows.length - 1, (index < 0 ? -1 : index) + delta))]));
        }
    };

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
                    if (collapsed.has(rowId(cursor))) {
                        toggle(rowId(cursor), false);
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
                if (cursor && cursor.kind !== 'doc' && !collapsed.has(rowId(cursor))) {
                    toggle(rowId(cursor), true);
                } else if (cursor && cursor.kind !== 'project') {
                    const parentId = cursor.kind === 'folder' ? cursor.folder.parent_id : cursor.doc.folder_id;
                    if (parentId) {
                        setCursorId(parentId);
                    }
                }
            },
        },
        { id: 'tree-open', keys: 'enter', label: 'Öffnen', group: 'Docs-Baum', run: () => cursor && (cursor.kind === 'doc' ? openDocument(cursor.doc) : toggle(rowId(cursor))) },
        { id: 'tree-rename', keys: 'f2', label: 'Umbenennen', group: 'Docs-Baum', run: () => cursor && (cursor.kind === 'folder' ? renameFolder(cursor.folder) : cursor.kind === 'doc' && setRenamingId(cursor.doc.id)) },
        { id: 'tree-copy-link', keys: 'shift+c', label: 'Link kopieren', group: 'Docs-Baum', run: () => cursor?.kind === 'doc' && copyText(new URL(docUrl(cursor.doc), window.location.origin).toString(), 'Link kopiert') },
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
                    trashDoc(cursor.doc, () => openDoc?.doc.id === cursor.doc.id && openDocument(null));
                }
            },
        },
    ]);

    const crumbs = [
        ...breadcrumbs.map((crumb) => (
            <Link key={crumb.id} href={`/projects/${crumb.id}`} className="sx-crumb-link">
                {crumb.emoji ?? <LabelDot color={crumb.color} />} {crumb.name}
            </Link>
        )),
        <ContextMenu key="self" items={() => projectMenu(project)}>
            <Link href={`/projects/${project.id}`} className="sx-crumb-link">
                {project.emoji && <span>{project.emoji}</span>} {project.name}
            </Link>
        </ContextMenu>,
        'Docs',
    ];

    return (
        <AppLayout title={`${project.name} · Docs`} detail={openDoc ? <DocSidebar key={openDoc.doc.id} data={openDoc} reload={RELOAD} afterTrash={() => openDocument(null)} /> : undefined}>
            <ViewHeader
                crumbs={crumbs}
                lead={project.emoji ? undefined : <LabelDot color={project.color} size={10} />}
                actions={
                    <>
                        {hasSubprojects && (
                            <DropdownMenu
                                align="end"
                                items={[{ label: 'Docs von Unterprojekten einblenden', checked: project.include_subproject_docs, onSelect: () => setSubprojectDocs(project, !project.include_subproject_docs) }]}
                                trigger={<IconButton icon="sliders-horizontal" label="Anzeige" size="sm" />}
                            />
                        )}
                        <IconButton icon="folder-plus" label="Neuer Ordner" size="sm" onClick={() => createFolder(containerFolderId ? { parent_id: containerFolderId } : { project_id: containerProjectId })} />
                        <Button size="sm" variant="primary" icon="plus" shortcut="C" onClick={() => newDoc()}>
                            Neuer Doc
                        </Button>
                    </>
                }
            >
                <Tabs value="docs" tabs={[{ value: 'overview', label: 'Übersicht', href: `/projects/${project.id}` }, { value: 'tasks', label: 'Aufgaben', href: `/projects/${project.id}/tasks` }, { value: 'docs', label: 'Docs', href: base }]} />
            </ViewHeader>
            <div className="sx-docs-split">
                <nav className="sx-docs-tree-col" aria-label="Docs-Baum">
                    <ContextMenu
                        items={() => [
                            { label: 'Neuer Doc', icon: 'plus', shortcut: 'C', onSelect: () => newDoc(null) },
                            { label: 'Neuer Ordner', icon: 'folder-plus', onSelect: () => createFolder({ project_id: project.id }) },
                        ]}
                    >
                        <div className="sx-docs-tree-area">
                            <DocTree
                                tree={tree}
                                projectId={project.id}
                                activeDocId={openDoc?.doc.id}
                                cursorId={cursorId}
                                renamingId={renamingId}
                                collapsed={collapsed}
                                onToggle={(id) => {
                                    setCursorId(id);
                                    toggle(id);
                                }}
                                onOpenDoc={openDocument}
                                onRename={setRenamingId}
                                empty={<p className="sx-docs-hint">Noch keine Docs. C legt einen an, Rechtsklick bietet Ordner.</p>}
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
                        <EmptyState icon="notebook" title="Wähle einen Doc" description="Oder lege mit C einen neuen an. Docs in Ordnern ziehst du per Drag and Drop um." action="Neuer Doc" shortcut="C" onAction={() => newDoc()} />
                    )}
                </section>
            </div>
        </AppLayout>
    );
}

const rowId = treeRowId;
