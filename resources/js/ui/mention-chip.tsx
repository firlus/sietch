import { router } from '@inertiajs/react';
import type { MouseEvent } from 'react';
import { linkedEntityMenu } from '@/lib/link-actions';
import type { EntityRef, EntityType } from '@/types';
import type { IconName } from '@/ui/icons';
import { ContextMenu } from '@/ui/menu';
import { Icon } from '@/ui/primitives';

const TYPE_ICONS: Record<EntityType, IconName> = {
    task: 'circle-check',
    doc: 'notebook',
    project: 'folder-kanban',
    mail: 'mail',
};

type MentionChipProps = {
    type: EntityType;
    id: string;
    alias?: string | null;
    entity?: EntityRef;
};

/** A mentioned entity: icon and its current title; trashed targets are struck through. */
export function MentionChip({ type, id, alias, entity }: MentionChipProps) {
    const trashed = entity?.trashed ?? false;
    const title = alias ?? entity?.title ?? '…';
    const tooltip = entity ? [entity.title, entity.subtitle, trashed ? 'gelöscht' : null].filter(Boolean).join(' · ') : `${type}:${id}`;

    const open = (event: MouseEvent) => {
        event.preventDefault();
        event.stopPropagation();
        if (entity?.url && !trashed) {
            router.visit(entity.url);
        }
    };

    const chip = (
        <span
            className={['sx-mention', trashed ? 'is-trashed' : '', entity?.closed ? 'is-closed' : ''].join(' ').trim()}
            title={tooltip}
            role="link"
            tabIndex={-1}
            data-entity={`${type}:${id}`}
            onMouseDown={(event) => event.preventDefault()}
            onClick={open}
        >
            <Icon name={trashed ? 'trash-2' : TYPE_ICONS[type]} size={12} />
            <span className="sx-mention-title">{title}</span>
        </span>
    );

    return entity ? <ContextMenu items={() => linkedEntityMenu(entity)}>{chip}</ContextMenu> : chip;
}
