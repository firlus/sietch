import { Link, router } from '@inertiajs/react';
import { ProjectCrumb } from '@/components/project-crumb';
import { DocBody, DocSidebar, DocTitle, type DocPageData } from '@/components/docs/doc-pane';
import AppLayout from '@/layouts/app-layout';
import { copyText } from '@/lib/clipboard';
import { createDoc, docUrl, trashDoc } from '@/lib/docs';
import { startLinking } from '@/lib/link-actions';
import { useShortcuts } from '@/lib/shortcuts';
import { useCreateHere } from '@/lib/use-create-here';
import { EmptyState } from '@/ui/data';
import { ViewHeader } from '@/ui/navigation';
import { Icon } from '@/ui/primitives';

export default function DocShow({ doc: data }: { doc: DocPageData | null }) {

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
        ...breadcrumbs.projects.map((crumb) =>
            crumb.id === lastProject?.id ? <ProjectCrumb key={crumb.id} project={crumb} href={`/projects/${crumb.id}/docs`} current /> : <ProjectCrumb key={crumb.id} project={crumb} href={`/projects/${crumb.id}`} />,
        ),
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
