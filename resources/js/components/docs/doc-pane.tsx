import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { LinkedEntities } from '@/components/linked-entities';
import { Timeline } from '@/components/timeline';
import type { Activity } from '@/lib/activity-text';
import { copyText } from '@/lib/clipboard';
import { docMenu, docTagEntries, docUrl, folderEntries, updateDoc } from '@/lib/docs';
import { projectPath } from '@/lib/projects';
import { rememberEntity } from '@/lib/recent';
import { projectPickerEntries } from '@/lib/task-actions';
import { useAutosave } from '@/lib/use-autosave';
import type { Doc, DocFolder, LinkedEntity, MentionMap } from '@/types';
import { PropertyList, PropertyPill } from '@/ui/data';
import { MarkdownEditor } from '@/ui/markdown-editor';
import { DropdownMenu } from '@/ui/menu';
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

export function DocTitle({ doc }: { doc: Doc }) {
    useEffect(() => {
        rememberEntity({ type: 'doc', id: doc.id, title: doc.title, subtitle: doc.project_path ?? null, url: docUrl(doc), icon: 'notebook', closed: false, trashed: false });
    }, [doc]);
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
export function DocBody({ data, reload = ['doc'] }: { data: DocPageData; reload?: string[] }) {
    const { doc } = data;
    const [value, setValue] = useState(doc.body);
    const focused = useRef(false);
    const { flush, reset } = useAutosave(value, (body) => updateDoc(doc, { body }, { only: reload }));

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

export function DocSidebar({ data, reload = ['doc'], afterTrash }: { data: DocPageData; reload?: string[]; afterTrash?: () => void }) {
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
                <DropdownMenu align="end" items={docMenu(doc, { projects, tags, folders: data.folders, afterTrash: afterTrash ?? (() => router.visit(doc.project_id ? `/projects/${doc.project_id}/docs` : '/docs')) })} trigger={<IconButton icon="ellipsis" label="Mehr" size="sm" />} />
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
                onSend={(body, done) => router.post(`/docs/${doc.id}/comments`, { body }, { preserveScroll: true, preserveState: true, only: reload, onSuccess: done })}
            />
        </div>
    );
}

