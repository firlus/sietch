import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { projectMenu } from '@/lib/projects';
import { ContextMenu } from '@/ui/menu';
import { LabelDot } from '@/ui/primitives';

export type CrumbProject = { id: string; name: string; emoji: string | null; color: string };

/**
 * One project in a breadcrumb. Only the deepest project (`current`) shows its
 * emoji or colour dot; ancestors show their name alone. Right-click opens the
 * project menu.
 */
export function ProjectCrumb({ project, href, current = false }: { project: CrumbProject; href?: string; current?: boolean }) {
    const { projects = [] } = usePage().props;
    const full = projects.find((item) => item.id === project.id);
    const content = (
        <>
            {current && (project.emoji ? <span>{project.emoji}</span> : <LabelDot color={project.color} />)} {project.name}
        </>
    );
    const element = href ? (
        <Link href={href} className="sx-crumb-link">
            {content}
        </Link>
    ) : (
        <span className="sx-crumb-link">{content}</span>
    );

    return full ? <ContextMenu items={() => projectMenu(full)}>{element}</ContextMenu> : element;
}

/** Breadcrumb items for a project and its ancestors, each linking to the project overview. */
export function projectCrumbs(ancestors: CrumbProject[], project: CrumbProject, currentHref: string | undefined = `/projects/${project.id}`): ReactNode[] {
    return [
        ...ancestors.map((crumb) => <ProjectCrumb key={crumb.id} project={crumb} href={`/projects/${crumb.id}`} />),
        <ProjectCrumb key={project.id} project={project} href={currentHref} current />,
    ];
}
