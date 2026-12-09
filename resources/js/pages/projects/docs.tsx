import type { DocPageData } from '@/components/docs/doc-pane';
import { DocWorkspace } from '@/components/docs/doc-workspace';
import { projectCrumbs } from '@/components/project-crumb';
import { ProjectHeader } from '@/components/project-header';
import type { DocTreeData, Project } from '@/types';

type ProjectDocsProps = {
    project: Project;
    breadcrumbs: Array<{ id: string; name: string; emoji: string | null; color: string }>;
    tree: DocTreeData;
    openDoc: DocPageData | null;
};

/** Project tab "Docs": folder tree on the left, the open doc next to it. */
export default function ProjectDocs({ project, breadcrumbs, tree, openDoc }: ProjectDocsProps) {
    const base = `/projects/${project.id}/docs`;

    return (
        <DocWorkspace
            title={`${project.name} · Docs`}
            crumbs={[...projectCrumbs(breadcrumbs, project), 'Docs']}
            tree={tree}
            rootProjectId={project.id}
            openDoc={openDoc}
            docHref={(docId) => (docId ? `${base}?doc=${docId}` : base)}
            below={<ProjectHeader project={project} active="docs" />}
        />
    );
}
