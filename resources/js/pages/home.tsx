import { Link, router, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { formatDayLong, greeting, isoDate, today } from '@/lib/format';
import { taskMenu } from '@/lib/task-actions';
import { completeTasks } from '@/lib/tasks';
import { setUi } from '@/lib/ui-store';
import type { Task } from '@/types';
import { EmptyState, ListRow, Widget } from '@/ui/data';
import { ContextMenu } from '@/ui/menu';
import { LabelDot, PriorityIcon, StatusIcon } from '@/ui/primitives';
import { DueLabel, TaskMeta } from '@/components/tasks/task-row';

type Dashboard = {
    due: Task[];
    upcoming: Task[];
    overdueCount: number;
    dueTodayCount: number;
    inboxCount: number;
    projects: Array<{ id: string; name: string; emoji: string | null; color: string; open: number; done: number }>;
};

function DashboardTask({ task }: { task: Task }) {
    const { projects = [], tags = [] } = usePage().props;

    return (
        <ContextMenu items={() => taskMenu([task], { projects, tags, open: (item) => router.visit(`/tasks/all?open=${item.key}`) })}>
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
                onClick={() => router.visit(`/tasks/today?open=${task.key}`)}
            />
        </ContextMenu>
    );
}

export default function Home({ dashboard }: { dashboard: Dashboard }) {
    const { auth } = usePage().props;
    const name = auth.user?.name ?? '';
    const summary = [
        dashboard.dueTodayCount ? <Link key="today" href="/tasks/today">{dashboard.dueTodayCount === 1 ? '1 Aufgabe' : `${dashboard.dueTodayCount} Aufgaben`} heute fällig</Link> : null,
        dashboard.overdueCount ? <Link key="overdue" href="/tasks/today" className="sx-danger-link">{dashboard.overdueCount} überfällig</Link> : null,
        dashboard.inboxCount ? <Link key="inbox" href="/tasks/inbox">{dashboard.inboxCount} im Eingang</Link> : null,
    ].filter(Boolean);
    const hasAnything = dashboard.due.length || dashboard.upcoming.length || dashboard.projects.length || dashboard.inboxCount;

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
