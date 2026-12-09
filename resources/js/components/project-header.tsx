import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { projectMenu } from '@/lib/projects';
import { setUi } from '@/lib/ui-store';
import type { Project } from '@/types';
import { DropdownMenu } from '@/ui/menu';
import { Tabs } from '@/ui/navigation';
import { Button, IconButton, LabelDot } from '@/ui/primitives';

export type ProjectTab = 'overview' | 'tasks' | 'docs' | 'mail';

/**
 * The shared head of every project view: emoji or colour dot, name, actions
 * and the tabs "Übersicht | Aufgaben | Docs". The page names the active tab.
 */
export function ProjectHeader({ project, active, counts = {}, actions }: { project: Project; active: ProjectTab; counts?: { tasks?: number; docs?: number }; actions?: ReactNode }) {
    const base = `/projects/${project.id}`;
    const hasMail = (usePage().props.mailboxes ?? []).length > 0;

    return (
        <div className="sx-project-head">
            <div className="sx-project-title">
                {project.emoji ? <span className="sx-project-emoji">{project.emoji}</span> : <LabelDot color={project.color} size={14} />}
                <h1 className="title-1">{project.name}</h1>
                {project.archived_at && <span className="sx-badge sx-badge-outline">Archiviert</span>}
                <span className="sx-grow" />
                {actions}
                <Button size="sm" variant="ghost" icon="folder-plus" onClick={() => setUi({ projectDialog: { parentId: project.id } })}>
                    Unterprojekt
                </Button>
                <DropdownMenu align="end" items={projectMenu(project)} trigger={<IconButton icon="ellipsis" label="Projektaktionen" size="sm" />} />
            </div>
            <Tabs
                value={active}
                tabs={[
                    { value: 'overview', label: 'Übersicht', href: base },
                    { value: 'tasks', label: 'Aufgaben', count: counts.tasks, href: `${base}/tasks` },
                    { value: 'docs', label: 'Docs', count: counts.docs, href: `${base}/docs` },
                    ...(hasMail ? [{ value: 'mail', label: 'Mails', href: `${base}/mail` }] : []),
                ]}
            />
        </div>
    );
}
