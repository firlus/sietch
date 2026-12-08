import { Link, router, usePage } from '@inertiajs/react';
import { TaskBoard } from '@/components/tasks/task-board';
import { TaskDetail } from '@/components/tasks/task-detail';
import { TaskList, type GroupBy } from '@/components/tasks/task-list';
import { TaskViewHeader, type TaskFilters } from '@/components/tasks/task-view-header';
import AppLayout from '@/layouts/app-layout';
import { isoDate, today } from '@/lib/format';
import { projectMenu } from '@/lib/projects';
import type { OpenTask } from '@/lib/tasks';
import type { Project, Task } from '@/types';
import { ContextMenu } from '@/ui/menu';
import { LabelDot } from '@/ui/primitives';
import type { IconName } from '@/ui/icons';

type View = 'inbox' | 'today' | 'upcoming' | 'all' | 'project';

export type TaskPageProps = {
    view: View;
    filters: TaskFilters;
    layout: 'list' | 'board';
    group: GroupBy | null;
    includeSubprojects: boolean;
    tasks: Task[];
    openTask: OpenTask | null;
    project?: Project;
    breadcrumbs?: Array<{ id: string; name: string; emoji: string | null; color: string }>;
};

const VIEWS: Record<Exclude<View, 'project'>, { title: string; icon: IconName; group: GroupBy; empty: { title: string; description: string } }> = {
    inbox: { title: 'Eingang', icon: 'inbox', group: 'none', empty: { title: 'Eingang ist leer', description: 'Aufgaben ohne Projekt landen hier. Drücke C, um eine zu erfassen.' } },
    today: { title: 'Heute', icon: 'calendar', group: 'due', empty: { title: 'Für heute ist nichts fällig', description: 'Überfällige und heute fällige Aufgaben erscheinen hier.' } },
    upcoming: { title: 'Demnächst', icon: 'calendar-days', group: 'due', empty: { title: 'Die nächsten 14 Tage sind frei', description: 'Aufgaben mit Fälligkeit in den nächsten zwei Wochen erscheinen hier.' } },
    all: { title: 'Alle Aufgaben', icon: 'list-todo', group: 'project', empty: { title: 'Keine offenen Aufgaben', description: 'Lege eine Aufgabe an oder lass einen Agenten über MCP welche erstellen.' } },
};

/** Opens or closes the detail panel through the URL, so back/forward and links work. */
export function setOpenTask(key: string | null): void {
    const url = new URL(window.location.href);
    if (key) {
        url.searchParams.set('open', key);
    } else {
        url.searchParams.delete('open');
    }
    router.visit(url.pathname + url.search, { preserveState: true, preserveScroll: true, only: ['openTask'], replace: !!key && url.searchParams.has('open') });
}

export function TaskWorkspace({ props, hideProjectId }: { props: TaskPageProps; hideProjectId?: string | null }) {
    const { projects = [], tags = [] } = usePage().props;
    const config = props.view === 'project' ? null : VIEWS[props.view];
    const groupBy = props.group ?? config?.group ?? 'status';
    const openKey = props.openTask?.task.key ?? null;
    const defaults = props.project ? { project_id: props.project.id } : props.view === 'today' ? { due_date: isoDate(today()) } : {};
    const empty = config?.empty ?? { title: 'Noch keine Aufgaben in diesem Projekt', description: 'Aufgaben in Unterprojekten zählen hier mit.' };
    const common = { tasks: props.tasks, projects, tags, openKey, onOpen: (task: Task) => setOpenTask(task.key), onClose: () => setOpenTask(null), defaults, hideProjectId };

    return props.layout === 'board' ? <TaskBoard {...common} /> : <TaskList {...common} groupBy={groupBy} empty={empty} reorder={groupBy === 'status' || groupBy === 'none' || groupBy === 'priority'} />;
}

export function taskDetail(props: TaskPageProps, projects: Project[], tags: ReturnType<typeof usePage>['props']['tags']) {
    return props.openTask ? <TaskDetail key={props.openTask.task.id} open={props.openTask} projects={projects} tags={tags ?? []} onClose={() => setOpenTask(null)} /> : undefined;
}

export default function TasksIndex(props: TaskPageProps) {
    const { projects = [], tags = [] } = usePage().props;
    const project = props.project;
    const config = props.view === 'project' ? null : VIEWS[props.view];
    const title = project?.name ?? config?.title ?? 'Aufgaben';

    const crumbs = project
        ? [
              ...(props.breadcrumbs ?? []).map((crumb) => (
                  <Link key={crumb.id} href={`/projects/${crumb.id}`} className="sx-crumb-link">
                      {crumb.emoji ?? <LabelDot color={crumb.color} />} {crumb.name}
                  </Link>
              )),
              <ContextMenu key="self" items={() => projectMenu(project)}>
                  <Link href={`/projects/${project.id}`} className="sx-crumb-link">
                      {project.emoji && <span>{project.emoji}</span>} {project.name}
                  </Link>
              </ContextMenu>,
              'Aufgaben',
          ]
        : ['Aufgaben', title];

    return (
        <AppLayout title={title} detail={taskDetail(props, projects, tags)}>
            <TaskViewHeader
                crumbs={crumbs}
                icon={project ? undefined : config?.icon}
                lead={project && !project.emoji ? <LabelDot color={project.color} size={10} /> : undefined}
                filters={props.filters}
                layout={props.layout}
                groupBy={props.group ?? config?.group ?? 'status'}
                count={props.tasks.length}
                includeSubprojects={project ? props.includeSubprojects : undefined}
                newDefaults={project ? { project_id: project.id } : props.view === 'today' ? { due_date: isoDate(today()) } : {}}
            />
            <TaskWorkspace props={props} hideProjectId={project?.id} />
        </AppLayout>
    );
}
