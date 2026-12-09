import { Link, router, usePage } from '@inertiajs/react';
import { DocBody, DocSidebar, DocTitle, type DocPageData } from '@/components/docs/doc-pane';
import AppLayout from '@/layouts/app-layout';
import { copyText } from '@/lib/clipboard';
import { createDoc, docUrl, trashDoc } from '@/lib/docs';
import { startLinking } from '@/lib/link-actions';
import { projectMenu } from '@/lib/projects';
import { useShortcuts } from '@/lib/shortcuts';
import { useCreateHere } from '@/lib/use-create-here';
import { EmptyState } from '@/ui/data';
import { ContextMenu } from '@/ui/menu';
import { ViewHeader } from '@/ui/navigation';
import { Icon, LabelDot } from '@/ui/primitives';

export default function DocShow({ doc: data }: { doc: DocPageData | null }) {
    const { projects = [] } = usePage().props;

    useCreateHere(() => createDoc(data ? { project_id: data.doc.project_id, folder_id: data.doc.folder_id } : {}));

    useShortcuts(
        data
            ? [
                  { id: 'doc-link', keys: 'l', label: 'Verknüpfen mit …', group: 'Doc', run: () => startLinking({ type: 'doc', id: data.doc.id, title: data.doc.title }) },
                  { id: 'doc-copy-link', keys: 'shift+c', label: 'Link kopieren', group: 'Doc', run: () => copyText(new URL(docUrl(data.doc), window.location.origin).toString(), 'Link kopiert') },
                  { id: 'doc-trash', keys: ['backspace', 'delete'], label: 'In den Papierkorb', group: 'Doc', run: () => trashDoc(data.doc, () => router.visit('/docs')) },
              ]
            : [],
    );

    if (!data) {
        return (
            <AppLayout title="Doc">
                <ViewHeader icon="notebook" crumbs={[<Link key="docs" href="/docs" className="sx-crumb-link">Docs</Link>]} />
                <EmptyState icon="trash-2" title="Dieser Doc liegt im Papierkorb" description="Er lässt sich dort wiederherstellen." action="Zu den Docs" onAction={() => router.visit('/docs')} />
            </AppLayout>
        );
    }

    const { doc, breadcrumbs } = data;
    const lastProject = breadcrumbs.projects.at(-1);
    const crumbs = [
        ...(breadcrumbs.projects.length === 0 ? [<Link key="docs" href="/docs" className="sx-crumb-link">Docs</Link>] : []),
        ...breadcrumbs.projects.map((crumb) => {
            const project = projects.find((item) => item.id === crumb.id);
            const link = (
                <Link key={crumb.id} href={crumb.id === lastProject?.id ? `/projects/${crumb.id}/docs` : `/projects/${crumb.id}`} className="sx-crumb-link">
                    {crumb.emoji ?? <LabelDot color={crumb.color} />} {crumb.name}
                </Link>
            );

            return project ? <ContextMenu key={crumb.id} items={() => projectMenu(project)}>{link}</ContextMenu> : link;
        }),
        ...breadcrumbs.folders.map((folder) => (
            <span key={folder.id} className="sx-crumb-plain">
                <Icon name="folder" size={12} /> {folder.name}
            </span>
        )),
        doc.title,
    ];

    return (
        <AppLayout title={doc.title} detail={<DocSidebar data={data} />}>
            <ViewHeader lead={<Icon name="notebook" size={16} className="sx-vh-icon" />} crumbs={crumbs} />
            <div className="sx-doc-page">
                <article className="sx-doc-article">
                    <DocTitle doc={doc} />
                    <DocBody key={doc.id} data={data} />
                </article>
            </div>
        </AppLayout>
    );
}
