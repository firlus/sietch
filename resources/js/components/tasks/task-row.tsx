import { forwardRef, type HTMLAttributes, type ReactNode } from 'react';
import { dueTone, formatDue, formatDuration } from '@/lib/format';
import { completeTasks } from '@/lib/tasks';
import type { Project, Tag, Task } from '@/types';
import { ListRow } from '@/ui/data';
import { cx, Icon, LabelDot, PriorityIcon, StatusIcon } from '@/ui/primitives';

export function DueLabel({ task }: { task: Task }) {
    const label = formatDue(task.due_date, task.due_time);
    if (!label) {
        return null;
    }
    const tone = dueTone(task.due_date, task.status === 'done' || task.status === 'canceled');

    return (
        <span className={cx('sx-due', tone === 'overdue' && 'is-overdue', tone === 'today' && 'is-today')}>
            {tone === 'overdue' && <Icon name="circle-alert" size={12} />}
            {label}
        </span>
    );
}

export function ProjectChip({ project }: { project: Project }) {
    return (
        <span className="sx-row-metaitem">
            {project.emoji ? <span className="sx-chip-emoji">{project.emoji}</span> : <LabelDot color={project.color} />}
            {project.name}
        </span>
    );
}

export function TaskMeta({ task, projects, tags, hideProjectId }: { task: Task; projects: Project[]; tags: Tag[]; hideProjectId?: string | null }) {
    const project = task.project_id && task.project_id !== hideProjectId ? projects.find((item) => item.id === task.project_id) : undefined;
    const taskTags = tags.filter((tag) => task.tag_ids.includes(tag.id));
    const items: ReactNode[] = [];

    if (task.subtask_count > 0) {
        items.push(
            <span key="sub" className="sx-row-metaitem" title="Unteraufgaben">
                <Icon name="list-checks" size={12} />
                {task.subtask_done_count}/{task.subtask_count}
            </span>,
        );
    }
    if (task.comment_count > 0) {
        items.push(
            <span key="comments" className="sx-row-metaitem" title="Kommentare">
                <Icon name="message-square" size={12} />
                {task.comment_count}
            </span>,
        );
    }
    if (task.recurrence_rule) {
        items.push(
            <span key="repeat" className="sx-row-metaitem" title={task.recurrence_label ?? 'Wiederholt sich'}>
                <Icon name="repeat" size={12} />
            </span>,
        );
    }
    if (task.duration_minutes) {
        items.push(
            <span key="duration" className="sx-row-metaitem" title="Dauer">
                <Icon name="timer" size={12} />
                {formatDuration(task.duration_minutes)}
            </span>,
        );
    }
    for (const tag of taskTags.slice(0, 3)) {
        items.push(
            <span key={tag.id} className="sx-row-metaitem sx-tag">
                <LabelDot color={tag.color} size={6} />
                {tag.name}
            </span>,
        );
    }
    if (project) {
        items.push(<ProjectChip key="project" project={project} />);
    }

    return items.length ? <>{items}</> : null;
}

type TaskRowProps = Omit<HTMLAttributes<HTMLDivElement>, 'title'> & {
    task: Task;
    projects: Project[];
    tags: Tag[];
    focused?: boolean;
    selected?: boolean;
    hideProjectId?: string | null;
    indent?: number;
    onCheck?: (checked: boolean) => void;
};

export const TaskRow = forwardRef<HTMLDivElement, TaskRowProps>(function TaskRow({ task, projects, tags, focused, selected, hideProjectId, indent = 0, onCheck, className, style, ...rest }, ref) {
    const closed = task.status === 'done' || task.status === 'canceled';
    const draft = task.id.startsWith('draft-');

    return (
        <ListRow
            ref={ref}
            data-task-id={task.id}
            focused={focused}
            selected={selected}
            pending={draft}
            done={closed}
            checkbox={selected ? true : false}
            onCheck={onCheck}
            className={className}
            style={indent ? { ...style, paddingLeft: 12 + indent * 20 } : style}
            leading={
                <>
                    <PriorityIcon priority={task.priority} />
                    <span className="sx-row-id">{draft ? '…' : task.key}</span>
                    <button
                        type="button"
                        className="sx-status-btn"
                        aria-label={closed ? 'Wieder öffnen' : 'Als erledigt markieren'}
                        onClick={(event) => {
                            event.stopPropagation();
                            if (!draft) {
                                completeTasks([task]);
                            }
                        }}
                    >
                        <StatusIcon status={task.status} />
                    </button>
                </>
            }
            title={task.title}
            meta={<TaskMeta task={task} projects={projects} tags={tags} hideProjectId={hideProjectId} />}
            trailing={<DueLabel task={task} />}
            {...rest}
        />
    );
});
