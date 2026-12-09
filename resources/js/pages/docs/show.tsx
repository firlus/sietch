import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { LinkedEntities } from '@/components/linked-entities';
import { Timeline } from '@/components/timeline';
import AppLayout from '@/layouts/app-layout';
import type { Activity } from '@/lib/activity-text';
import { copyText } from '@/lib/clipboard';
import { createDoc, docMenu, docTagEntries, docUrl, folderEntries, trashDoc, updateDoc } from '@/lib/docs';
import { startLinking } from '@/lib/link-actions';
import { projectMenu, projectPath } from '@/lib/projects';
import { useShortcuts } from '@/lib/shortcuts';
import { projectPickerEntries } from '@/lib/task-actions';
import { useAutosave } from '@/lib/use-autosave';
import { useCreateHere } from '@/lib/use-create-here';
import type { Doc, DocFolder, LinkedEntity, MentionMap } from '@/types';
import { EmptyState, PropertyList, PropertyPill } from '@/ui/data';
import { MarkdownEditor } from '@/ui/markdown-editor';
import { ContextMenu, DropdownMenu } from '@/ui/menu';
import { ViewHeader } from '@/ui/navigation';
import { Icon, IconButton, LabelDot } from '@/ui/primitives';

type Comment = { id: string; body: string; actor: { type: 'user' | 'agent'; name: string }; created_at: string };

export type DocPageData = {
    doc: Doc & { body: string };
    breadcrumbs: { projects: Array<{ id: string; name: string; emoji: string | null; color: string }>; folders: Array<{ id: string; name: string }> };
    folders: DocFolder[];
    links: LinkedEntity[];
    mentions: MentionMap;
    comments: Comment[];
    activities: Activity[];
};

function DocTitle({ doc }: { doc: Doc }) {
    const [value, setValue] = useState(doc.title);
    const ref = useRef<HTMLTextAreaElement>(null);
    useEffect(() => setValue(doc.title), [doc.title]);

    const save = () => {
        const title = value.trim();
        if (title === '') {
            setValue(doc.title);
        } else if (title !== doc.title) {
            updateDoc(doc, { title });
        }
    };

    return (
        <textarea
            ref={ref}
            className="title-1 sx-doc-title"
            rows={1}
            value={value}
            aria-label="Titel"
            placeholder="Ohne Titel"
            onChange={(event) => setValue(event.target.value.replace(/\n/g, ''))}
            onBlur={save}
            onKeyDown={(event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    save();
                    ref.current?.blur();
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    setValue(doc.title);
                    ref.current?.blur();
                }
            }}
        />
    );
}

/** The body editor; autosaves after a pause and when leaving the page. */
function DocBody({ data }: { data: DocPageData }) {
    const { doc } = data;
    const [value, setValue] = useState(doc.body);
    const focused = useRef(false);
    const { flush, reset } = useAutosave(value, (body) => updateDoc(doc, { body }, { only: ['doc'] }));

    useEffect(() => {
        if (!focused.current && doc.body !== value) {
            reset(doc.body);
            setValue(doc.body);
        }
        // Only react to changes from the server.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [doc.body]);

    return (
        <MarkdownEditor
            variant="full"
            value={value}
            mentions={data.mentions}
            autoFocus={doc.body === ''}
            placeholder="Schreib los. [[ verknüpft Aufgaben und Docs."
            ariaLabel="Inhalt"
            onChange={setValue}
            onFocus={() => {
                focused.current = true;
            }}
            onBlur={() => {
                focused.current = false;
                flush();
            }}
        />
    );
}

function DocSidebar({ data }: { data: DocPageData }) {
    const { projects = [], tags = [] } = usePage().props;
    const { doc } = data;
    const project = projects.find((item) => item.id === doc.project_id);
    const folder = data.folders.find((item) => item.id === doc.folder_id);
    const docTags = tags.filter((tag) => doc.tag_ids.includes(tag.id));

    return (
        <div className="sx-detail" data-overlay-scope="detail">
            <div className="sx-detail-top">
                <span className="micro sx-muted">DOC</span>
                <span className="sx-grow" />
                <IconButton icon="link" label="Link kopieren" shortcut="⇧C" size="sm" onClick={() => copyText(new URL(docUrl(doc), window.location.origin).toString(), 'Link kopiert')} />
                <DropdownMenu align="end" items={docMenu(doc, { projects, tags, folders: data.folders, afterTrash: () => router.visit(doc.project_id ? `/projects/${doc.project_id}/docs` : '/docs') })} trigger={<IconButton icon="ellipsis" label="Mehr" size="sm" />} />
            </div>
            <PropertyList
                rows={[
                    {
                        label: 'Projekt',
                        value: (
                            <DropdownMenu
                                items={projectPickerEntries(projects, doc.project_id, (projectId) => updateDoc(doc, { project_id: projectId }))}
                                width={280}
                                trigger={<PropertyPill lead={project ? project.emoji ? <span>{project.emoji}</span> : <LabelDot color={project.color} /> : <Icon name="inbox" size={12} />} label={project ? projectPath(project.id, projects) ?? project.name : 'Eingang'} shortcut="M" />}
                            />
                        ),
                    },
                    { label: 'Ordner', value: <DropdownMenu items={folderEntries(data.folders, doc.folder_id, (folderId) => updateDoc(doc, { folder_id: folderId }))} trigger={<PropertyPill icon="folder" label={folder?.name} placeholder="Kein Ordner" />} /> },
                    {
                        label: 'Labels',
                        value: (
                            <DropdownMenu
                                items={docTagEntries(doc, tags, projects)}
                                trigger={<PropertyPill icon={docTags.length ? undefined : 'tag'} lead={docTags.length ? <span className="sx-tag-dots">{docTags.map((tag) => <LabelDot key={tag.id} color={tag.color} size={6} />)}</span> : undefined} label={docTags.map((tag) => tag.name).join(', ') || undefined} placeholder="Label hinzufügen" shortcut="shift+L" />}
                            />
                        ),
                    },
                ]}
            />
            <LinkedEntities links={data.links} />
            <Timeline
                noun="doc"
                comments={data.comments}
                activities={data.activities}
                mentions={data.mentions}
                onSend={(body, done) => router.post(`/docs/${doc.id}/comments`, { body }, { preserveScroll: true, preserveState: true, only: ['doc'], onSuccess: done })}
            />
        </div>
    );
}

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
