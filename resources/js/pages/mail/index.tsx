import { router, usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { MailList } from '@/components/mail/mail-list';
import { MailReader } from '@/components/mail/mail-reader';
import { projectCrumbs } from '@/components/project-crumb';
import { ProjectHeader } from '@/components/project-header';
import AppLayout from '@/layouts/app-layout';
import type { Project } from '@/types';
import { composeMail, openTaskFromMail, replyTo, setMailViewFilter, setOpenMail, type MailChanges, type MailFolder, type MailThread, type OpenMail } from '@/lib/mails';
import { Tabs, ViewHeader } from '@/ui/navigation';
import { Button, IconButton } from '@/ui/primitives';
import { useCreateHere } from '@/lib/use-create-here';

type View = 'all' | 'inbox' | 'mailbox' | 'project';

export type MailPageProps = {
    view: View;
    folder: MailFolder;
    limit: number;
    threads: { data: MailThread[]; has_more: boolean };
    openThread: OpenMail | null;
    mailbox?: { id: string; name: string; email: string; last_error: string | null; synced_at: string | null };
    project?: Project;
    breadcrumbs?: Array<{ id: string; name: string; emoji: string | null; color: string }>;
};

const FOLDER_LABELS: Record<MailFolder, string> = { inbox: 'Eingang', archive: 'Archiv', sent: 'Gesendet' };

const EMPTY: Record<MailFolder, { title: string; description: string }> = {
    inbox: { title: 'Inbox Zero', description: 'Keine Mail wartet. Neue Mails erscheinen hier, sobald das Postfach synchronisiert ist.' },
    archive: { title: 'Archiv ist leer', description: 'Archivierte Mails (E) landen hier.' },
    sent: { title: 'Noch nichts gesendet', description: 'Gesendete Mails erscheinen hier.' },
};

/** Which conversations leave the list after a change in this view. */
export function leavesFolder(view: View, folder: MailFolder) {
    return (thread: MailThread, changes: MailChanges): boolean => {
        if ('is_archived' in changes && folder !== 'sent' && (folder === 'inbox' ? changes.is_archived : !changes.is_archived)) {
            return true;
        }

        return view === 'inbox' && 'project_id' in changes && changes.project_id !== null && thread.project_id === null;
    };
}

export function folderHref(pageUrl: string, folder: MailFolder): string {
    const url = new URL(pageUrl, 'http://sietch.local');
    url.searchParams.delete('open');
    url.searchParams.delete('limit');
    folder === 'inbox' ? url.searchParams.delete('folder') : url.searchParams.set('folder', folder);

    return url.pathname + url.search;
}

export function loadMore(limit: number): void {
    const url = new URL(window.location.href);
    url.searchParams.set('limit', String(limit + 50));
    router.visit(url.pathname + url.search, { preserveState: true, preserveScroll: true, replace: true, only: ['threads', 'limit'] });
}

export default function MailIndex(props: MailPageProps) {
    const page = usePage();
    const { projects = [], tags = [] } = page.props;
    const project = props.project;
    const title = project ? project.name : props.view === 'inbox' ? 'Mail-Eingang' : props.view === 'mailbox' ? (props.mailbox?.name ?? 'Postfach') : 'Alle Mails';

    useEffect(() => setMailViewFilter(leavesFolder(props.view, props.folder)), [props.view, props.folder]);
    useCreateHere(() => composeMail({ mailbox_id: props.mailbox?.id, project_id: project?.id ?? null }));

    const context = { reply: (thread: MailThread, mode: 'reply' | 'reply-all' | 'forward') => replyTo(thread.id, mode), createTask: openTaskFromMail };
    const detail = props.openThread ? <MailReader key={props.openThread.mail.id} open={props.openThread} projects={projects} tags={tags} onClose={() => setOpenMail(null)} context={context} /> : undefined;

    return (
        <AppLayout title={title} detail={detail}>
            <ViewHeader
                crumbs={project ? [...projectCrumbs(props.breadcrumbs ?? [], project), 'Mails'] : ['Mail', title]}
                icon={project ? undefined : props.view === 'inbox' ? 'inbox' : 'mail'}
                count={props.threads.data.length}
                actions={
                    <>
                        <Button size="sm" variant="ghost" icon="square-pen" shortcut="C" onClick={() => composeMail({ mailbox_id: props.mailbox?.id, project_id: project?.id ?? null })}>
                            Neue Mail
                        </Button>
                        {props.mailbox && <IconButton icon="refresh-cw" label={props.mailbox.last_error ? `Fehler: ${props.mailbox.last_error}` : 'Jetzt abrufen'} size="sm" onClick={() => router.post(`/mailboxes/${props.mailbox!.id}/sync`, {}, { preserveScroll: true, preserveState: true })} />}
                    </>
                }
            >
                <Tabs value={props.folder} tabs={(['inbox', 'archive', 'sent'] as MailFolder[]).map((folder) => ({ value: folder, label: FOLDER_LABELS[folder], href: folderHref(page.url, folder) }))} />
            </ViewHeader>
            {project && <ProjectHeader project={project} active="mail" />}
            <MailList
                hideProjectId={project?.id}
                threads={props.threads.data}
                hasMore={props.threads.has_more}
                projects={projects}
                tags={tags}
                openId={props.openThread?.mail.id ?? null}
                onOpen={(thread) => setOpenMail(thread.id)}
                onClose={() => setOpenMail(null)}
                empty={EMPTY[props.folder]}
                onLoadMore={() => loadMore(props.limit)}
                context={context}
            />
        </AppLayout>
    );
}
