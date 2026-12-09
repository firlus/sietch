import { forwardRef, type HTMLAttributes } from 'react';
import { ProjectChip } from '@/components/tasks/task-row';
import { formatListDate } from '@/lib/format';
import type { MailThread } from '@/lib/mails';
import type { Project, Tag } from '@/types';
import { ListRow } from '@/ui/data';
import { cx, Icon, LabelDot } from '@/ui/primitives';

type MailRowProps = Omit<HTMLAttributes<HTMLDivElement>, 'title'> & {
    thread: MailThread;
    projects: Project[];
    tags: Tag[];
    focused?: boolean;
    selected?: boolean;
    hideProjectId?: string | null;
    onCheck?: (checked: boolean) => void;
};

/** One conversation in a mail list (design system: MailPage › Liste). */
export const MailRow = forwardRef<HTMLDivElement, MailRowProps>(function MailRow({ thread, projects, tags, focused, selected, hideProjectId, onCheck, className, ...rest }, ref) {
    const project = thread.project_id && thread.project_id !== hideProjectId ? projects.find((item) => item.id === thread.project_id) : undefined;
    const threadTags = tags.filter((tag) => thread.tag_ids.includes(tag.id));
    const sender = thread.direction === 'out' && thread.count === 1 ? `An ${thread.to ?? ''}` : thread.participants.join(', ');

    return (
        <ListRow
            ref={ref}
            data-mail-id={thread.id}
            focused={focused}
            selected={selected}
            checkbox={selected ? true : false}
            onCheck={onCheck}
            className={cx('sx-mailrow', thread.unread && 'is-unread', className)}
            leading={<span className={cx('sx-row-unread', thread.unread && 'is-on')} aria-label={thread.unread ? 'Ungelesen' : undefined} />}
            title={
                <>
                    <span className="sx-mail-from">
                        {sender}
                        {thread.count > 1 && <span className="sx-mail-count">{thread.count}</span>}
                    </span>
                    <span className="sx-mail-subject">
                        {thread.subject}
                        {thread.snippet && <span className="sx-mail-snippet"> – {thread.snippet}</span>}
                    </span>
                </>
            }
            meta={
                <>
                    {thread.has_attachments && <Icon name="paperclip" size={12} label="Anhang" />}
                    {threadTags.slice(0, 2).map((tag) => (
                        <span key={tag.id} className="sx-row-metaitem sx-tag">
                            <LabelDot color={tag.color} size={6} />
                            {tag.name}
                        </span>
                    ))}
                    {project && <ProjectChip project={project} />}
                </>
            }
            trailing={<span className="sx-row-time">{formatListDate(thread.date)}</span>}
            {...rest}
        />
    );
});
