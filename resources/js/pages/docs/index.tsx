import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { DocTree, useCollapsedFolders } from '@/components/docs/doc-tree';
import AppLayout from '@/layouts/app-layout';
import { createDoc, createFolder, docMenu, docUrl } from '@/lib/docs';
import { formatTimestamp } from '@/lib/format';
import { useShortcuts } from '@/lib/shortcuts';
import { useCreateHere } from '@/lib/use-create-here';
import type { Doc, DocTreeData } from '@/types';
import { EmptyState } from '@/ui/data';
import { ContextMenu } from '@/ui/menu';
import { ViewHeader } from '@/ui/navigation';
import { Button, cx, Icon, IconButton } from '@/ui/primitives';

type DocsIndexProps = { inbox: DocTreeData; recent: Doc[] };

/** Docs area: the inbox tree (docs without a project) and recently changed docs. */
export default function DocsIndex({ inbox, recent }: DocsIndexProps) {
    const { projects = [], tags = [] } = usePage().props;
    const { collapsed, toggle } = useCollapsedFolders();
    const [cursor, setCursor] = useState(0);

    useCreateHere(() => createDoc());

    useShortcuts([
        { id: 'docs-down', keys: ['j', 'down'], label: 'Cursor nach unten', group: 'Docs', run: () => setCursor((index) => Math.min(recent.length - 1, index + 1)) },
        { id: 'docs-up', keys: ['k', 'up'], label: 'Cursor nach oben', group: 'Docs', run: () => setCursor((index) => Math.max(0, index - 1)) },
        { id: 'docs-open', keys: 'enter', label: 'Öffnen', group: 'Docs', run: () => recent[cursor] && router.visit(docUrl(recent[cursor])) },
    ]);

    return (
        <AppLayout title="Docs">
            <ViewHeader
                icon="notebook"
                crumbs={['Docs']}
                count={recent.length}
                actions={
                    <>
                        <IconButton icon="folder-plus" label="Neuer Ordner" size="sm" onClick={() => createFolder({ project_id: null })} />
                        <Button size="sm" variant="primary" icon="plus" shortcut="C" onClick={() => createDoc()}>
                            Neuer Doc
                        </Button>
                    </>
                }
            />
            <div className="sx-docs-split">
                <nav className="sx-docs-tree-col" aria-label="Eingang">
                    <div className="sx-docs-col-label">
                        <Icon name="inbox" size={12} /> Eingang
                    </div>
                    <DocTree tree={inbox} projectId={null} collapsed={collapsed} onToggle={toggle} empty={<p className="sx-docs-hint">Docs ohne Projekt erscheinen hier.</p>} />
                </nav>
                <section className="sx-docs-main" aria-label="Zuletzt geändert">
                    <div className="sx-docs-col-label">Zuletzt geändert</div>
                    {recent.length === 0 ? (
                        <EmptyState icon="notebook" title="Noch keine Docs" description="Docs sind Markdown-Dokumente mit Live-Vorschau. [[ verknüpft sie mit Aufgaben und Projekten." action="Neuer Doc" shortcut="C" onAction={() => createDoc()} />
                    ) : (
                        <div className="sx-doc-list" role="list">
                            {recent.map((doc, index) => (
                                <ContextMenu key={doc.id} items={() => docMenu(doc, { projects, tags })}>
                                    <button type="button" role="listitem" className={cx('sx-doc-list-row', index === cursor && 'is-cursor')} onClick={() => router.visit(docUrl(doc))} onMouseEnter={() => setCursor(index)}>
                                        <Icon name="notebook" size={14} />
                                        <span className="sx-doc-list-title">{doc.title}</span>
                                        <span className="sx-doc-list-excerpt">{doc.excerpt}</span>
                                        <span className="sx-doc-list-meta">{doc.project_path ?? 'Eingang'}</span>
                                        <span className="sx-doc-list-meta sx-tabular">{formatTimestamp(doc.updated_at)}</span>
                                    </button>
                                </ContextMenu>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
