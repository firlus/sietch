import { router, usePage } from '@inertiajs/react';
import type { DocPageData } from '@/components/docs/doc-pane';
import { ALL_PROJECTS } from '@/components/docs/doc-tree';
import { DocWorkspace } from '@/components/docs/doc-workspace';
import { createDoc, docMenu } from '@/lib/docs';
import { formatTimestamp } from '@/lib/format';
import type { Doc, DocTreeData } from '@/types';
import { EmptyState } from '@/ui/data';
import { ContextMenu } from '@/ui/menu';
import { Icon } from '@/ui/primitives';

type DocsIndexProps = {
    /** "all" = every project (/docs), "inbox" = docs without a project (/docs/inbox). */
    scope: 'all' | 'inbox';
    tree: DocTreeData;
    openDoc: DocPageData | null;
    recent: Doc[];
};

function RecentDocs({ recent, onOpen }: { recent: Doc[]; onOpen: (doc: Doc) => void }) {
    const { projects = [], tags = [] } = usePage().props;

    if (recent.length === 0) {
        return <EmptyState icon="notebook" title="Noch keine Docs" description="Docs sind Markdown-Dokumente mit Live-Vorschau. [[ verknüpft sie mit Aufgaben und Projekten." action="Neues Doc" shortcut="C" onAction={() => createDoc()} />;
    }

    return (
        <section className="sx-docs-main" aria-label="Zuletzt geändert">
            <div className="sx-docs-col-label">Zuletzt geändert</div>
            <div className="sx-doc-list" role="list">
                {recent.map((doc) => (
                    <ContextMenu key={doc.id} items={() => docMenu(doc, { projects, tags })}>
                        <button type="button" role="listitem" className="sx-doc-list-row" onClick={() => onOpen(doc)}>
                            <Icon name="notebook" size={14} />
                            <span className="sx-doc-list-title">{doc.title}</span>
                            <span className="sx-doc-list-excerpt">{doc.excerpt}</span>
                            <span className="sx-doc-list-meta">{doc.project_path ?? 'Eingang'}</span>
                            <span className="sx-doc-list-meta sx-tabular">{formatTimestamp(doc.updated_at)}</span>
                        </button>
                    </ContextMenu>
                ))}
            </div>
        </section>
    );
}

/**
 * The docs area: /docs shows every project with its subprojects, folders and
 * docs; /docs/inbox the docs without a project. /docs/{id} is /docs with that
 * doc open.
 */
export default function DocsIndex({ scope, tree, openDoc, recent }: DocsIndexProps) {
    const inbox = scope === 'inbox';
    const base = inbox ? '/docs/inbox' : '/docs';
    const docHref = (docId: string | null) => (docId ? `${base}?doc=${docId}` : base);

    return (
        <DocWorkspace
            title={inbox ? 'Docs-Eingang' : 'Docs'}
            icon={inbox ? 'inbox' : 'notebook'}
            crumbs={inbox ? ['Docs', 'Eingang'] : ['Docs']}
            tree={tree}
            rootProjectId={inbox ? null : ALL_PROJECTS}
            openDoc={openDoc}
            docHref={docHref}
            treeLabel={inbox ? 'Docs ohne Projekt' : 'Alle Projekte'}
            treeEmpty={<p className="sx-docs-hint">{inbox ? 'Docs ohne Projekt erscheinen hier. C legt einen an.' : 'Noch keine Projekte mit Docs.'}</p>}
            empty={inbox ? undefined : <RecentDocs recent={recent} onOpen={(doc) => router.visit(docHref(doc.id), { preserveState: true, preserveScroll: true, only: ['openDoc', 'tree'] })} />}
        />
    );
}
