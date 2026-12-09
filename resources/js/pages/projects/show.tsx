import { Link, router, usePage } from '@inertiajs/react';
import { TaskViewHeader } from '@/components/tasks/task-view-header';
import AppLayout from '@/layouts/app-layout';
import { createDoc, docMenu, docUrl } from '@/lib/docs';
import { formatTimestamp } from '@/lib/format';
import { projectMenu } from '@/lib/projects';
import { setUi } from '@/lib/ui-store';
import type { Doc, Project, Task } from '@/types';
import { Widget } from '@/ui/data';
import { ContextMenu, DropdownMenu } from '@/ui/menu';
import { Tabs } from '@/ui/navigation';
import { Button, Icon, IconButton, LabelDot } from '@/ui/primitives';
import { DueLabel } from '@/components/tasks/task-row';
import { setOpenTask, taskDetail, TaskWorkspace, type TaskPageProps } from '../tasks/index';

type Overview = {
    sections: Array<{ type: 'task'; label: string; open: number; done: number; overdue: number; items: Task[] } | { type: 'doc'; label: string; count: number; items: Doc[] }>;
    subprojects: Array<Project & { open: number; done: number }>;
};

function Progress({ open, done }: { open: number; done: number }) {
    const total = open + done;
    const ratio = total ? Math.round((done / total) * 100) : 0;

    return (
        <span className="sx-progress" title={`${done} von ${total} erledigt`}>
            <span className="sx-progress-bar">
                <span style={{ width: `${ratio}%` }} />
            </span>
            <span className="sx-progress-label">{ratio} %</span>
        </span>
    );
}

/**
 * Project overview: everything in the project and all subprojects, grouped
 * by entity type. Tasks are the first type; every later type adds a section.
 */
export default function ProjectShow(props: TaskPageProps & { project: Project; overview: Overview }) {
    const { projects = [], tags = [] } = usePage().props;
    const { project, overview } = props;
    const tasks = overview.sections.find((section) => section.type === 'task');
    const docs = overview.sections.find((section) => section.type === 'doc');

    const crumbs = [
        ...(props.breadcrumbs ?? []).map((crumb) => (
            <Link key={crumb.id} href={`/projects/${crumb.id}`} className="sx-crumb-link">
                {crumb.emoji ?? <LabelDot color={crumb.color} />} {crumb.name}
            </Link>
        )),
        <ContextMenu key="self" items={() => projectMenu(project)}>
            <span className="sx-crumb-link">
                {project.emoji && <span>{project.emoji}</span>} {project.name}
            </span>
        </ContextMenu>,
    ];

    return (
        <AppLayout title={project.name} detail={taskDetail(props, projects, tags)}>
            <TaskViewHeader
                crumbs={crumbs}
                lead={project.emoji ? undefined : <LabelDot color={project.color} size={10} />}
                filters={props.filters}
                layout={props.layout}
                groupBy={props.group ?? 'status'}
                count={props.tasks.length}
                includeSubprojects={props.includeSubprojects}
                newDefaults={{ project_id: project.id }}
            />
            <div className="sx-project-scroll">
                <div className="sx-project-head">
                    <div className="sx-project-title">
                        {project.emoji ? <span className="sx-project-emoji">{project.emoji}</span> : <LabelDot color={project.color} size={14} />}
                        <h1 className="title-1">{project.name}</h1>
                        {project.archived_at && <span className="sx-badge sx-badge-outline">Archiviert</span>}
                        <span className="sx-grow" />
                        <Button size="sm" variant="ghost" icon="folder-plus" onClick={() => setUi({ projectDialog: { parentId: project.id } })}>
                            Unterprojekt
                        </Button>
                        <DropdownMenu align="end" items={projectMenu(project)} trigger={<IconButton icon="ellipsis" label="Projektaktionen" size="sm" />} />
                    </div>
                    <Tabs value="overview" tabs={[{ value: 'overview', label: 'Übersicht', href: `/projects/${project.id}` }, { value: 'tasks', label: 'Aufgaben', count: tasks?.open, href: `/projects/${project.id}/tasks` }, { value: 'docs', label: 'Docs', href: `/projects/${project.id}/docs` }]} />
                </div>

                <div className="sx-project-grid">
                    {tasks && (
                        <Widget title="Aufgaben" icon="circle-check">
                            <div className="sx-stats">
                                <div>
                                    <span className="sx-stat-value">{tasks.open}</span>
                                    <span className="sx-stat-label">offen</span>
                                </div>
                                <div>
                                    <span className="sx-stat-value">{tasks.done}</span>
                                    <span className="sx-stat-label">erledigt</span>
                                </div>
                                <div className={tasks.overdue ? 'is-danger' : undefined}>
                                    <span className="sx-stat-value">{tasks.overdue}</span>
                                    <span className="sx-stat-label">überfällig</span>
                                </div>
                            </div>
                            <Progress open={tasks.open} done={tasks.done} />
                        </Widget>
                    )}
                    <Widget title="Nächste 7 Tage" icon="calendar-days" count={tasks?.items.length}>
                        {tasks && tasks.items.length > 0 ? (
                            tasks.items.map((task) => (
                                <button key={task.id} type="button" className="sx-mini-row" onClick={() => setOpenTask(task.key)}>
                                    <span className="sx-row-id">{task.key}</span>
                                    <span className="sx-mini-title">{task.title}</span>
                                    <DueLabel task={task} />
                                </button>
                            ))
                        ) : (
                            <p className="sx-muted small sx-widget-empty">Nichts fällig in den nächsten sieben Tagen.</p>
                        )}
                    </Widget>
                    {docs && (
                        <Widget title="Docs" icon="notebook" count={docs.count} action="Neuer Doc" onAction={() => createDoc({ project_id: project.id })}>
                            {docs.items.length > 0 ? (
                                docs.items.map((doc) => (
                                    <ContextMenu key={doc.id} items={() => docMenu(doc, { projects, tags })}>
                                        <button type="button" className="sx-mini-row" onClick={() => router.visit(docUrl(doc))}>
                                            <Icon name="notebook" size={14} />
                                            <span className="sx-mini-title">{doc.title}</span>
                                            <span className="sx-muted small">{doc.project_id !== project.id ? doc.project_path : formatTimestamp(doc.updated_at)}</span>
                                        </button>
                                    </ContextMenu>
                                ))
                            ) : (
                                <p className="sx-muted small sx-widget-empty">Noch keine Docs.</p>
                            )}
                        </Widget>
                    )}
                    {overview.subprojects.length > 0 && (
                        <Widget title="Unterprojekte" icon="folder-kanban" count={overview.subprojects.length} span={2}>
                            {overview.subprojects.map((child) => (
                                <ContextMenu key={child.id} items={() => projectMenu(child)}>
                                    <Link href={`/projects/${child.id}`} className="sx-mini-row">
                                        {child.emoji ? <span>{child.emoji}</span> : <LabelDot color={child.color} />}
                                        <span className="sx-mini-title">{child.name}</span>
                                        <span className="sx-muted small">{child.open} offen</span>
                                        <Progress open={child.open} done={child.done} />
                                        <Icon name="chevron-right" size={12} className="sx-muted" />
                                    </Link>
                                </ContextMenu>
                            ))}
                        </Widget>
                    )}
                </div>

                <div className="sx-project-tasks">
                    <TaskWorkspace props={{ ...props, view: 'project' }} hideProjectId={project.id} />
                </div>
            </div>
        </AppLayout>
    );
}
