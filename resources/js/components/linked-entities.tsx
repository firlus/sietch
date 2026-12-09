import { linkedEntityMenu, openEntity, TYPE_LABELS } from '@/lib/link-actions';
import type { EntityRef, LinkedEntity } from '@/types';
import { ContextMenu } from '@/ui/menu';
import { cx, Icon } from '@/ui/primitives';
import type { IconName } from '@/ui/icons';

const ORDER: Array<EntityRef['type']> = ['task', 'doc', 'mail', 'project'];
const GROUP_LABELS: Record<EntityRef['type'], string> = { task: 'Aufgaben', doc: 'Docs', mail: 'Mails', project: 'Projekte' };

/** "Verknüpft": every entity connected to the open one, grouped by type. */
export function LinkedEntities({ links }: { links: LinkedEntity[] }) {
    const groups = ORDER.map((type) => [type, links.filter((link) => link.type === type)] as const).filter(([, items]) => items.length > 0);

    return (
        <div className="sx-detail-section">
            <span className="micro sx-muted">VERKNÜPFT</span>
            {groups.length === 0 && (
                <span className="sx-linked-empty">
                    Noch nichts verknüpft. <code>[[</code> im Text oder <kbd>L</kbd>
                </span>
            )}
            {groups.map(([type, items]) => (
                <div key={type} className="sx-linked-group" aria-label={GROUP_LABELS[type]}>
                    {items.map((entity) => (
                        <ContextMenu key={`${entity.type}:${entity.id}`} items={() => linkedEntityMenu(entity, entity)}>
                            <button
                                type="button"
                                className={cx('sx-linked-row', entity.trashed && 'is-trashed', entity.closed && 'is-closed')}
                                onClick={() => openEntity(entity)}
                                title={entity.trashed ? 'Gelöscht' : `${TYPE_LABELS[entity.type]} öffnen`}
                            >
                                <Icon name={(entity.trashed ? 'trash-2' : entity.icon) as IconName} size={14} />
                                <span className="sx-linked-title">{entity.title}</span>
                                {entity.subtitle && <span className="sx-linked-sub">{entity.subtitle}</span>}
                                {entity.kinds.includes('created_from') ? (
                                    <span className="sx-linked-sub">{entity.type === 'mail' ? 'aus Mail erstellt' : 'Aufgabe daraus'}</span>
                                ) : entity.kinds.includes('related') ? null : (
                                    <Icon name="message-square" size={12} className="sx-linked-kind" label="Erwähnung" />
                                )}
                            </button>
                        </ContextMenu>
                    ))}
                </div>
            ))}
        </div>
    );
}
