import * as DialogPrimitive from '@radix-ui/react-dialog';
import { router, usePage } from '@inertiajs/react';
import { Command } from 'cmdk';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { projectPath, projectTree } from '@/lib/projects';
import { createTask, openTaskPanel, type OpenTask } from '@/lib/tasks';

export { openTaskPanel };
import { toggleTheme } from '@/lib/theme';
import { newEntityActions, useNewEntityContext } from '@/lib/create-actions';
import { linkEntities, openEntity } from '@/lib/link-actions';
import { recentEntities } from '@/lib/recent';
import { setUi, useUi } from '@/lib/ui-store';
import type { Doc, EntityRef, Project, Task } from '@/types';
import type { IconName } from '@/ui/icons';
import { cx, EntityIcon, Icon, Kbd, LabelDot, StatusIcon, type EntityType } from '@/ui/primitives';

type Item = {
    id: string;
    type: EntityType;
    title: string;
    sub?: string;
    meta?: string;
    shortcut?: string;
    lead?: ReactNode;
    muted?: boolean;
    keywords?: string;
    run: (inSidePanel: boolean) => void;
};

type Scope = 'all' | 'action' | 'task' | 'doc' | 'mail' | 'project';

const SCOPES: Array<{ id: Scope; label: string; prefix?: string }> = [
    { id: 'all', label: 'Alles' },
    { id: 'task', label: 'Aufgaben', prefix: 't' },
    { id: 'doc', label: 'Docs', prefix: 'd' },
    { id: 'mail', label: 'Mails', prefix: 'm' },
    { id: 'project', label: 'Projekte', prefix: 'j' },
    { id: 'action', label: 'Befehle', prefix: '>' },
];

const GROUP_LABELS: Record<string, string> = { recent: 'Zuletzt geöffnet', action: 'Befehle', task: 'Aufgaben', doc: 'Docs', mail: 'Mails', project: 'Projekte', more: 'Weitere Treffer', link: 'Verknüpfen mit …' };

/** "task:ULID" item IDs → entity reference, for linking. */
function entityOf(itemId: string): { type: string; id: string } | null {
    const [type, id] = itemId.split(':');

    return ['task', 'doc', 'mail', 'project'].includes(type) && id ? { type, id } : null;
}

function highlight(text: string, query: string): ReactNode {
    if (!query) {
        return text;
    }
    const index = text.toLowerCase().indexOf(query.toLowerCase());
    if (index < 0) {
        return text;
    }

    return (
        <>
            {text.slice(0, index)}
            <mark>{text.slice(index, index + query.length)}</mark>
            {text.slice(index + query.length)}
        </>
    );
}

export function CommandPalette() {
    const open = useUi((state) => state.palette.open);
    const initialQuery = useUi((state) => state.palette.query);
    const linkFrom = useUi((state) => state.palette.linkFrom);
    const { props } = usePage<{ tasks?: Task[]; openTask?: OpenTask | null; openDoc?: { doc: { id: string } } | null; openThread?: { mail: { id: string } } | null; mailboxes?: Array<{ id: string; name: string }>; project?: Project; recent?: Doc[]; tree?: { docs: Doc[] } }>();
    const [selected, setSelected] = useState('');
    const [entities, setEntities] = useState<EntityRef[]>([]);
    const projects = props.projects ?? [];
    const [input, setInput] = useState('');
    const [scope, setScope] = useState<Scope>('all');
    const [remote, setRemote] = useState<EntityRef[]>([]);
    const abort = useRef<AbortController | null>(null);

    useEffect(() => {
        if (open) {
            setInput(initialQuery ?? '');
            setScope('all');
            setRemote([]);
            setEntities([]);
        }
    }, [open, initialQuery]);

    let query = input;
    let activeScope = scope;
    if (input.startsWith('>')) {
        activeScope = 'action';
        query = input.slice(1).trimStart();
    } else {
        const match = /^([tjdm]):\s*(.*)$/i.exec(input);
        if (match) {
            activeScope = ({ t: 'task', j: 'project', d: 'doc', m: 'mail' } as const)[match[1].toLowerCase() as 't' | 'j' | 'd' | 'm'];
            query = match[2];
        }
    }
    const needle = query.trim().toLowerCase();

    useEffect(() => {
        abort.current?.abort();
        if (!open || needle.length < 2 || activeScope === 'action' || activeScope === 'project') {
            setRemote([]);

            return;
        }
        const controller = new AbortController();
        abort.current = controller;
        const timer = window.setTimeout(() => {
            const types = activeScope === 'all' ? 'task,doc,mail' : activeScope;
            fetch(`/entities/search?q=${encodeURIComponent(query.trim())}&types=${types}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
                .then((response) => (response.ok ? response.json() : { results: [] }))
                .then((data: { results: EntityRef[] }) => setRemote(data.results))
                .catch(() => undefined);
        }, 150);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [needle, activeScope, open, query]);

    useEffect(() => {
        if (!open || !linkFrom) {
            return;
        }
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(`/entities/search?q=${encodeURIComponent(input.trim())}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
                .then((response) => (response.ok ? response.json() : { results: [] }))
                .then((data: { results: EntityRef[] }) => setEntities(data.results.filter((entity) => !(entity.type === linkFrom.type && entity.id === linkFrom.id))))
                .catch(() => undefined);
        }, 120);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [open, linkFrom, input]);

    const close = () => setUi({ palette: { open: false } });
    const currentEntity = props.openTask ? { type: 'task', id: props.openTask.task.id } : props.openDoc ? { type: 'doc', id: props.openDoc.doc.id } : props.openThread ? { type: 'mail', id: props.openThread.mail.id } : null;
    const createContext = useNewEntityContext();
    const go = (href: string) => () => router.visit(href);

    const actions: Item[] = useMemo(() => {
        const command = (id: string, title: string, icon: IconName, run: () => void, shortcut?: string, keywords?: string): Item => ({
            id: `action:${id}`,
            type: 'action',
            title,
            shortcut,
            keywords,
            lead: (
                <span className="sx-entity sx-entity-action">
                    <Icon name={icon} size={14} />
                </span>
            ),
            run,
        });

        return [
            ...newEntityActions(createContext).map((action) => command(action.id, action.command, action.icon, action.run, action.shortcut, action.keywords)),
            command('home', 'Zur Übersicht', 'house', go('/'), 'G H', 'dashboard start'),
            command('inbox', 'Zum Eingang', 'inbox', go('/inbox'), 'G I', 'ohne projekt'),
            command('task-inbox', 'Aufgaben-Eingang', 'inbox', go('/tasks/inbox'), undefined, 'aufgaben ohne projekt'),
            command('doc-inbox', 'Docs-Eingang', 'inbox', go('/docs/inbox'), undefined, 'docs ordner ohne projekt'),
            command('today', 'Heute fällig', 'calendar', go('/tasks/today'), 'G T', 'aufgaben'),
            command('upcoming', 'Demnächst', 'calendar-days', go('/tasks/upcoming'), 'G U', 'woche'),
            command('all', 'Alle Aufgaben', 'list-todo', go('/tasks/all'), 'G A'),
            command('docs', 'Zu Docs', 'notebook', go('/docs'), 'G N', 'dokumente notizen'),
            command('mail', 'Zu Mail', 'mail', go('/mail'), 'G M', 'mails postfach e-mail'),
            command('mail-inbox', 'Mail-Eingang', 'inbox', go('/mail/inbox'), undefined, 'mails ohne projekt'),
            ...(props.mailboxes ?? []).map((mailbox) => command(`mailbox-${mailbox.id}`, `Zu ${mailbox.name}`, 'mail', go(`/mail/mailboxes/${mailbox.id}`), undefined, 'postfach mail')),
            command('tags', 'Labels verwalten', 'tag', go('/tags'), undefined, 'tags'),
            command('settings', 'Einstellungen', 'settings', go('/settings/profile'), 'mod+,', 'profil passwort'),
            command('mcp', 'MCP und Agenten einrichten', 'bot', go('/settings/integrations'), undefined, 'claude code desktop agent ki'),
            command('theme', 'Hell / Dunkel wechseln', 'sun', () => toggleTheme(), 'mod+shift+l', 'theme dunkel hell farbe'),
            command('shortcuts', 'Alle Tastenkürzel', 'command', () => setUi({ shortcuts: true }), '?', 'hilfe tasten'),
        ];
    }, [createContext.projectId, createContext.inDocs, props.mailboxes]);

    const projectItems: Item[] = useMemo(
        () =>
            projectTree(projects).map(({ project, path }) => ({
                id: `project:${project.id}`,
                type: 'project',
                title: project.name,
                sub: path !== project.name ? path : undefined,
                muted: !!project.archived_at,
                lead: project.emoji ? <span className="sx-cmdk-emoji">{project.emoji}</span> : <LabelDot color={project.color} />,
                run: () => router.visit(`/projects/${project.id}`),
            })),
        [projects],
    );

    const taskItem = (task: Task): Item => ({
        id: `task:${task.id}`,
        type: 'task',
        title: task.title,
        sub: projectPath(task.project_id, projects) ?? 'Eingang',
        muted: task.status === 'done' || task.status === 'canceled',
        lead: <StatusIcon status={task.status} />,
        run: () => openTaskPanel(task.id),
    });

    const entityItem = (entity: EntityRef & { snippet?: string | null }): Item => ({
        id: `${entity.type}:${entity.id}`,
        type: entity.type as EntityType,
        title: entity.title,
        sub: entity.snippet ?? entity.subtitle ?? undefined,
        muted: entity.closed,
        run: () => openEntity(entity),
    });
    const docItem = (doc: Doc): Item => ({
        id: `doc:${doc.id}`,
        type: 'doc',
        title: doc.title,
        sub: doc.project_path ?? undefined,
        run: () => router.visit(`/docs/${doc.id}`),
    });

    const match = (item: Item) => !needle || `${item.title} ${item.sub ?? ''} ${item.keywords ?? ''}`.toLowerCase().includes(needle);
    const localTasks = (props.tasks ?? []).filter((task) => !task.id.startsWith('draft-')).map(taskItem).filter(match);
    const knownDocs = new Map<string, Doc>();
    [...(props.recent ?? []), ...(props.tree?.docs ?? [])].forEach((doc) => knownDocs.set(doc.id, doc));
    const localDocs = [...knownDocs.values()].map(docItem).filter(match);
    const localIds = new Set([...localTasks, ...localDocs].map((item) => item.id));
    const remoteDocs = remote.filter((entity) => entity.type === 'doc').map(entityItem).filter((item) => !localIds.has(item.id));
    const remoteMails = remote.filter((entity) => entity.type === 'mail').map(entityItem);
    const moreTasks = remote.filter((entity) => entity.type === 'task').map(entityItem).filter((item) => !localIds.has(item.id));

    const limit = activeScope === 'all' ? 5 : 30;
    const groups: Array<[string, Item[]]> = [];
    if (activeScope === 'all' && !needle) {
        groups.push(['recent', recentEntities().map((entity) => entityItem(entity as EntityRef))]);
    }
    if (activeScope === 'all' || activeScope === 'action') {
        groups.push(['action', actions.filter(match).slice(0, activeScope === 'all' && !needle ? 6 : limit)]);
    }
    if (activeScope === 'all' || activeScope === 'task') {
        groups.push(['task', localTasks.slice(0, limit)]);
    }
    if (activeScope === 'all' || activeScope === 'doc') {
        groups.push(['doc', [...localDocs, ...remoteDocs].slice(0, limit)]);
    }
    if (activeScope === 'all' || activeScope === 'mail') {
        groups.push(['mail', remoteMails.slice(0, limit)]);
    }
    if (activeScope === 'all' || activeScope === 'project') {
        groups.push(['project', projectItems.filter(match).slice(0, limit)]);
    }
    if ((activeScope === 'all' || activeScope === 'task') && moreTasks.length) {
        groups.push(['more', moreTasks.slice(0, limit)]);
    }
    if (linkFrom) {
        groups.length = 0;
        groups.push([
            'link',
            entities.map((entity) => ({
                id: `${entity.type}:${entity.id}`,
                type: (entity.type === 'doc' ? 'doc' : entity.type) as EntityType,
                title: entity.title,
                sub: entity.subtitle ?? undefined,
                muted: entity.closed,
                run: () => linkEntities(linkFrom, entity),
            })),
        ]);
    }
    const nonEmpty = groups.filter(([, items]) => items.length > 0);

    const createFromQuery = () => {
        if (!query.trim()) {
            return;
        }
        createTask({ title: query.trim() });
        close();
    };

    return (
        <DialogPrimitive.Root open={open} onOpenChange={(value) => !value && close()}>
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="sx-scrim sx-scrim-cmdk" />
                <DialogPrimitive.Content className="sx-cmdk-floating" aria-label="Omni-Search" onOpenAutoFocus={(event) => event.preventDefault()}>
                    <DialogPrimitive.Title className="sr-only">Suchen</DialogPrimitive.Title>
                    <DialogPrimitive.Description className="sr-only">Aufgaben, Docs, Projekte und Befehle finden</DialogPrimitive.Description>
                    <Command
                        className="sx-cmdk"
                        shouldFilter={false}
                        loop
                        value={selected}
                        onValueChange={setSelected}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter' && event.altKey && !linkFrom && currentEntity) {
                                const target = entityOf(selected);
                                if (target && !(target.type === currentEntity.type && target.id === currentEntity.id)) {
                                    event.preventDefault();
                                    linkEntities(currentEntity, target);
                                    close();
                                }

                                return;
                            }
                            if (linkFrom) {
                                return;
                            }
                            if (event.key === 'Tab') {
                                event.preventDefault();
                                const index = SCOPES.findIndex((item) => item.id === scope);
                                setScope(SCOPES[(index + (event.shiftKey ? SCOPES.length - 1 : 1)) % SCOPES.length].id);
                            } else if (event.key === 'Backspace' && input === '' && scope !== 'all') {
                                setScope('all');
                            } else if (event.key === 'Enter' && (event.metaKey || event.ctrlKey) && nonEmpty.length === 0) {
                                event.preventDefault();
                                createFromQuery();
                            }
                        }}
                    >
                        <div className="sx-cmdk-input">
                            <Icon name="search" size={16} />
                            {linkFrom ? <span className="sx-cmdk-scope">Verknüpfen: {linkFrom.title}</span> : activeScope !== 'all' && <span className="sx-cmdk-scope">{SCOPES.find((item) => item.id === activeScope)?.label}</span>}
                            <Command.Input autoFocus value={input} onValueChange={setInput} placeholder={linkFrom ? 'Verknüpfen mit …' : 'Suchen oder Befehl eingeben…'} />
                            <Kbd keys="esc" size="sm" />
                        </div>
                        {!linkFrom && <div className="sx-cmdk-scopes" role="tablist">
                            {SCOPES.map((item) => (
                                <button key={item.id} type="button" role="tab" aria-selected={activeScope === item.id} className={cx('sx-chip', activeScope === item.id && 'is-on')} onClick={() => setScope(item.id)}>
                                    {item.label}
                                    {item.prefix && <span className="sx-chip-prefix">{item.prefix === '>' ? '>' : `${item.prefix}:`}</span>}
                                </button>
                            ))}
                        </div>}
                        <Command.List className="sx-cmdk-list">
                            {nonEmpty.length === 0 && (
                                <div className="sx-cmdk-empty">
                                    {needle && linkFrom ? (
                                        <>Nichts gefunden für „{input.trim()}“.</>
                                    ) : needle ? (
                                        <>
                                            Nichts gefunden für „{query.trim()}“. <span className="sx-muted">Mit</span> <Kbd keys="mod+enter" size="sm" /> <span className="sx-muted">als neue Aufgabe anlegen.</span>
                                        </>
                                    ) : (
                                        <span className="sx-muted">{linkFrom ? 'Tippe, um eine Aufgabe, ein Doc oder ein Projekt zu finden.' : 'Tippe, um Aufgaben, Docs, Projekte und Befehle zu finden.'}</span>
                                    )}
                                </div>
                            )}
                            {nonEmpty.map(([group, items]) => (
                                <Command.Group key={group} heading={GROUP_LABELS[group]} className="sx-cmdk-grp">
                                    {items.map((item) => (
                                        <Command.Item
                                            key={item.id}
                                            value={item.id}
                                            className={cx('sx-cmdk-item', item.muted && 'is-muted')}
                                            onSelect={() => {
                                                close();
                                                item.run(false);
                                            }}
                                        >
                                            {item.lead ?? <EntityIcon type={item.type} />}
                                            <span className="sx-cmdk-title">{highlight(item.title, query.trim())}</span>
                                            {item.sub && <span className="sx-cmdk-sub">{item.sub}</span>}
                                            <span className="sx-cmdk-meta">{item.meta}</span>
                                            {item.shortcut ? <Kbd keys={item.shortcut} size="sm" /> : <Kbd keys="enter" size="sm" className="sx-cmdk-enter" />}
                                        </Command.Item>
                                    ))}
                                </Command.Group>
                            ))}
                        </Command.List>
                        <div className="sx-cmdk-foot">
                            <span>
                                <Kbd keys={['up', 'down']} size="sm" /> Navigieren
                            </span>
                            <span>
                                <Kbd keys="enter" size="sm" /> {linkFrom ? 'Verknüpfen' : 'Öffnen'}
                            </span>
                            {!linkFrom && currentEntity && (
                                <span>
                                    <Kbd keys="alt+enter" size="sm" /> Verknüpfen
                                </span>
                            )}
                            <span>
                                <Kbd keys="tab" size="sm" /> Bereich
                            </span>
                            <span className="sx-cmdk-foot-right">
                                <Kbd keys={['>']} size="sm" /> nur Befehle
                            </span>
                        </div>
                    </Command>
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
