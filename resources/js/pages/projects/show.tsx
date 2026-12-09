import { Link, router, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { projectCrumbs } from '@/components/project-crumb';
import { ProjectHeader } from '@/components/project-header';
import { TaskDetail } from '@/components/tasks/task-detail';
import { DueLabel } from '@/components/tasks/task-row';
import AppLayout from '@/layouts/app-layout';
import { createDoc, docMenu, docUrl } from '@/lib/docs';
import { formatListDate, formatTimestamp } from '@/lib/format';
import type { MailThread } from '@/lib/mails';
import { projectMenu } from '@/lib/projects';
import type { OpenTask } from '@/lib/tasks';
import { setUi } from '@/lib/ui-store';
import { useCreateHere } from '@/lib/use-create-here';
import type { Doc, Project, Task } from '@/types';
import { EmptyState, Widget } from '@/ui/data';
import { ContextMenu } from '@/ui/menu';
import { ViewHeader } from '@/ui/navigation';
import { Button, Icon, LabelDot, StatusIcon } from '@/ui/primitives';
import { setOpenTask } from '../tasks/index';

type TaskSection = { type: 'task'; label: string; open: number; done: number; overdue: number; items: Task[] };
type DocSection = { type: 'doc'; label: string; count: number; items: Doc[] };
type MailSection = { type: 'mail'; label: string; total: number; unread: number; items: MailThread[] };
type Section = TaskSection | DocSection | MailSection;

type Overview = {
    sections: Section[];
    subprojects: Array<Project & { open: number; done: number }>;
};

type ProjectShowProps = {
    project: Project;
    breadcrumbs: Array<{ id: string; name: string; emoji: string | null; color: string }>;
    overview: Overview;
    openTask: OpenTask | null;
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

type SectionContext = { project: Project; projects: Project[]; tags: NonNullable<ReturnType<typeof usePage>['props']['tags']> };

/**
 * One renderer per entity type. A new entity type adds its section on the
 * server (`ProjectController::overview`) and one entry here.
 */
const SECTION_WIDGETS: { [K in Section['type']]: (section: Extract<Section, { type: K }>, context: SectionContext) => ReactNode } = {
    mail: (section, { project }) => (
        <Widget title={section.label} icon="mail" count={section.unread || undefined} action="Alle Mails" onAction={() => router.visit(`/projects/${project.id}/mail`)}>
            {section.items.length > 0 ? (
                section.items.map((thread) => (
                    <button key={thread.id} type="button" className="sx-mini-row" onClick={() => router.visit(`/projects/${project.id}/mail?open=${thread.id}`)}>
                        <span className={thread.unread ? 'sx-row-unread is-on' : 'sx-row-unread'} />
                        <span className="sx-mini-title">
                            {thread.unread ? <b>{thread.participants.join(', ')}</b> : thread.participants.join(', ')} {thread.subject}
                        </span>
                        <span className="sx-muted small">{formatListDate(thread.date)}</span>
                    </button>
                ))
            ) : (
                <p className="sx-muted small sx-widget-empty">Keine Mail wartet. {section.total} im Archiv oder gesendet.</p>
            )}
        </Widget>
    ),
    task: (section, { project }) => (
        <>
            <Widget title={section.label} icon="circle-check" count={section.open} action="Alle Aufgaben" onAction={() => router.visit(`/projects/${project.id}/tasks`)}>
                <div className="sx-stats">
                    <div>
                        <span className="sx-stat-value">{section.open}</span>
                        <span className="sx-stat-label">offen</span>
                    </div>
                    <div>
                        <span className="sx-stat-value">{section.done}</span>
                        <span className="sx-stat-label">erledigt</span>
                    </div>
                    <div className={section.overdue ? 'is-danger' : undefined}>
                        <span className="sx-stat-value">{section.overdue}</span>
                        <span className="sx-stat-label">überfällig</span>
                    </div>
                </div>
                <Progress open={section.open} done={section.done} />
            </Widget>
            <Widget title="Nächste 7 Tage" icon="calendar-days" count={section.items.length}>
                {section.items.length > 0 ? (
                    section.items.map((task) => (
                        <button key={task.id} type="button" className="sx-mini-row" onClick={() => setOpenTask(task.id)}>
                            <StatusIcon status={task.status} />
                            <span className="sx-mini-title">{task.title}</span>
                            <DueLabel task={task} />
                        </button>
                    ))
                ) : (
                    <p className="sx-muted small sx-widget-empty">Nichts fällig in den nächsten sieben Tagen.</p>
                )}
            </Widget>
        </>
    ),
    doc: (section, { project, projects, tags }) => (
        <Widget title={section.label} icon="notebook" count={section.count} action="Alle Docs" onAction={() => router.visit(`/projects/${project.id}/docs`)}>
            {section.items.length > 0 ? (
                section.items.map((doc) => (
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
    ),
};

function isEmpty(section: Section): boolean {
    return section.type === 'task' ? section.open + section.done === 0 : section.type === 'mail' ? section.total === 0 : section.count === 0;
}

/**
 * Project overview: one card per entity type for the project and all
 * subprojects. The full lists live in the tabs "Aufgaben" and "Docs".
 */
export default function ProjectShow({ project, breadcrumbs, overview, openTask }: ProjectShowProps) {
    const { projects = [], tags = [] } = usePage().props;
    const context: SectionContext = { project, projects, tags };
    const newTask = () => setUi({ newTask: { defaults: { project_id: project.id } } });
    const empty = overview.sections.every(isEmpty) && overview.subprojects.length === 0;

    useCreateHere(newTask);

    const detail = openTask ? <TaskDetail key={openTask.task.id} open={openTask} projects={projects} tags={tags} onClose={() => setOpenTask(null)} /> : undefined;

    return (
        <AppLayout title={project.name} detail={detail}>
            <ViewHeader crumbs={projectCrumbs(breadcrumbs, project, undefined)} />
            <div className="sx-project-scroll">
                <ProjectHeader project={project} active="overview" />

                {empty ? (
                    <div className="sx-project-empty">
                        <EmptyState icon="folder-kanban" title="Dieses Projekt ist noch leer" description="Aufgaben und Docs in Unterprojekten zählen hier mit." action="Neue Aufgabe" shortcut="C" onAction={newTask} />
                        <Button size="sm" variant="ghost" icon="notebook" onClick={() => createDoc({ project_id: project.id })}>
                            Neues Doc
                        </Button>
                    </div>
                ) : (
                    <div className="sx-project-grid">
                        {overview.sections.map((section) => (
                            <SectionWidget key={section.type} section={section} context={context} />
                        ))}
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
                )}
            </div>
        </AppLayout>
    );
}

function SectionWidget({ section, context }: { section: Section; context: SectionContext }) {
    const render = SECTION_WIDGETS[section.type] as (section: Section, context: SectionContext) => ReactNode;

    return <>{render(section, context)}</>;
}
