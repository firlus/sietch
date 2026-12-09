import { Link, router, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { formatDayLong, formatListDate, greeting, isoDate, today } from '@/lib/format';
import type { MailThread } from '@/lib/mails';
import { taskMenu } from '@/lib/task-actions';
import { completeTasks } from '@/lib/tasks';
import { setUi } from '@/lib/ui-store';
import type { Task } from '@/types';
import { EmptyState, ListRow, Widget } from '@/ui/data';
import { ContextMenu } from '@/ui/menu';
import { Icon, LabelDot, PriorityIcon, StatusIcon } from '@/ui/primitives';
import type { IconName } from '@/ui/icons';
import { DueLabel, TaskMeta } from '@/components/tasks/task-row';

type Dashboard = {
    due: Task[];
    upcoming: Task[];
    overdueCount: number;
    dueTodayCount: number;
    inbox: { task: number; doc: number; mail: number };
    unreadMails: MailThread[] | null;
    unreadMailCount: number;
    projects: Array<{ id: string; name: string; emoji: string | null; color: string; open: number; done: number }>;
};

/** Inbox entries per entity type; a new type adds one entry. */
const INBOX_TYPES: Array<{ key: keyof Dashboard['inbox']; label: string; icon: IconName; href: string }> = [
    { key: 'task', label: 'Aufgaben', icon: 'circle-check', href: '/tasks/inbox' },
    { key: 'doc', label: 'Docs und Ordner', icon: 'notebook', href: '/docs/inbox' },
    { key: 'mail', label: 'Mails', icon: 'mail', href: '/mail/inbox' },
];

function DashboardTask({ task }: { task: Task }) {
    const { projects = [], tags = [] } = usePage().props;

    return (
        <ContextMenu items={() => taskMenu([task], { projects, tags, open: (item) => router.visit(`/tasks/all?open=${item.id}`) })}>
            <ListRow
                dense
                done={task.status === 'done'}
                leading={
                    <>
                        <PriorityIcon priority={task.priority} />
                        <button type="button" className="sx-status-btn" aria-label="Als erledigt markieren" onClick={(event) => { event.stopPropagation(); completeTasks([task]); }}>
                            <StatusIcon status={task.status} />
                        </button>
                    </>
                }
                title={task.title}
                meta={<TaskMeta task={task} projects={projects} tags={tags} />}
                trailing={<DueLabel task={task} />}
                onClick={() => router.visit(`/tasks/today?open=${task.id}`)}
            />
        </ContextMenu>
    );
}

export default function Home({ dashboard }: { dashboard: Dashboard }) {
    const { auth } = usePage().props;
    const name = auth.user?.name ?? '';
    const inboxTotal = dashboard.inbox.task + dashboard.inbox.doc + (dashboard.inbox.mail ?? 0);
    const summary = [
        dashboard.dueTodayCount ? <Link key="today" href="/tasks/today">{dashboard.dueTodayCount === 1 ? '1 Aufgabe' : `${dashboard.dueTodayCount} Aufgaben`} heute fällig</Link> : null,
        dashboard.overdueCount ? <Link key="overdue" href="/tasks/today" className="sx-danger-link">{dashboard.overdueCount} überfällig</Link> : null,
        inboxTotal ? <Link key="inbox" href="/inbox">{inboxTotal} im Eingang</Link> : null,
        dashboard.unreadMailCount ? <Link key="mail" href="/mail">{dashboard.unreadMailCount === 1 ? '1 ungelesene Mail' : `${dashboard.unreadMailCount} ungelesene Mails`}</Link> : null,
    ].filter(Boolean);
    const hasAnything = dashboard.due.length || dashboard.upcoming.length || dashboard.projects.length || inboxTotal;

    return (
        <AppLayout title="Übersicht">
            <div className="sx-dash">
                <div className="sx-dash-hello">
                    <h1 className="display" style={{ margin: 0 }}>
                        {greeting(name)}
                    </h1>
                    <p className="sx-dash-sub">
                        {formatDayLong(isoDate(today()))}
                        {summary.length > 0 && <> · </>}
                        {summary.map((item, index) => (
                            <span key={index}>
                                {index > 0 && ', '}
                                {item}
                            </span>
                        ))}
                    </p>
                </div>
                {!hasAnything ? (
                    <EmptyState icon="circle-check" title="Alles erledigt" description="Lege eine Aufgabe an oder verbinde einen Agenten über MCP, der für dich organisiert." action="Aufgabe anlegen" shortcut="C" onAction={() => setUi({ newTask: { defaults: {} } })} />
                ) : (
                    <div className="sx-dash-grid">
                        <Widget title="Fällig" icon="calendar" count={dashboard.due.length} action="Alle" actionShortcut="g t" onAction={() => router.visit('/tasks/today')}>
                            {dashboard.due.length ? dashboard.due.map((task) => <DashboardTask key={task.id} task={task} />) : <p className="sx-muted small sx-widget-empty">Heute ist nichts fällig.</p>}
                        </Widget>
                        <Widget title="Nächste 7 Tage" icon="calendar-days" count={dashboard.upcoming.length} action="Alle" actionShortcut="g u" onAction={() => router.visit('/tasks/upcoming')}>
                            {dashboard.upcoming.length ? dashboard.upcoming.map((task) => <DashboardTask key={task.id} task={task} />) : <p className="sx-muted small sx-widget-empty">Die nächste Woche ist frei.</p>}
                        </Widget>
                        {dashboard.unreadMails && (
                            <Widget title="Ungelesene Mails" icon="mail" count={dashboard.unreadMailCount} action="Alle" actionShortcut="g m" onAction={() => router.visit('/mail')}>
                                {dashboard.unreadMails.length ? (
                                    dashboard.unreadMails.map((thread) => (
                                        <Link key={thread.id} href={`/mail?open=${thread.id}`} className="sx-mini-row">
                                            <span className="sx-row-unread is-on" />
                                            <span className="sx-mini-title">
                                                <b>{thread.participants.join(', ')}</b> {thread.subject}
                                            </span>
                                            <span className="sx-muted small">{formatListDate(thread.date)}</span>
                                        </Link>
                                    ))
                                ) : (
                                    <p className="sx-muted small sx-widget-empty">Alles gelesen.</p>
                                )}
                            </Widget>
                        )}
                        {inboxTotal > 0 && (
                            <Widget title="Eingang" icon="inbox" count={inboxTotal} action="Öffnen" actionShortcut="g i" onAction={() => router.visit('/inbox')} span={2}>
                                {INBOX_TYPES.filter((type) => dashboard.inbox[type.key] > 0).map((type) => (
                                    <Link key={type.key} href={type.href} className="sx-mini-row">
                                        <Icon name={type.icon} size={14} />
                                        <span className="sx-mini-title">{type.label}</span>
                                        <span className="sx-muted small">{dashboard.inbox[type.key]} ohne Projekt</span>
                                    </Link>
                                ))}
                            </Widget>
                        )}
                        <Widget title="Projekte" icon="folder-kanban" count={dashboard.projects.length} span={2} action="Neues Projekt" onAction={() => setUi({ projectDialog: {} })}>
                            {dashboard.projects.length ? (
                                dashboard.projects.map((project) => {
                                    const total = project.open + project.done;
                                    const ratio = total ? Math.round((project.done / total) * 100) : 0;

                                    return (
                                        <Link key={project.id} href={`/projects/${project.id}`} className="sx-mini-row">
                                            {project.emoji ? <span>{project.emoji}</span> : <LabelDot color={project.color} />}
                                            <span className="sx-mini-title">{project.name}</span>
                                            <span className="sx-muted small">{project.open} offen</span>
                                            <span className="sx-progress" title={`${project.done} von ${total} erledigt`}>
                                                <span className="sx-progress-bar">
                                                    <span style={{ width: `${ratio}%` }} />
                                                </span>
                                                <span className="sx-progress-label">{ratio} %</span>
                                            </span>
                                        </Link>
                                    );
                                })
                            ) : (
                                <p className="sx-muted small sx-widget-empty">Noch keine Projekte. Projekte bündeln Aufgaben und später Mails, Termine und Dateien.</p>
                            )}
                        </Widget>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
