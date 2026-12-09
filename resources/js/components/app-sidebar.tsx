import { router, usePage } from '@inertiajs/react';
import { updateThreads } from '@/lib/mails';
import { useConnectionStatus } from '@laravel/echo-react';
import { useEffect, useMemo, useState } from 'react';
import { newEntityEntries, useNewEntityContext } from '@/lib/create-actions';
import { useDragSource, useDropZone, type DragData } from '@/lib/dnd';
import { moveProject, projectMenu, projectTree, type ProjectNode } from '@/lib/projects';
import { updateTasks } from '@/lib/tasks';
import { toggleTheme } from '@/lib/theme';
import { setUi } from '@/lib/ui-store';
import type { Project } from '@/types';
import { ContextMenu, DropdownMenu } from '@/ui/menu';
import { LogoMark } from '@/ui/logo';
import { moveDoc, moveFolder } from '@/lib/docs';
import { SidebarItem, SyncIndicator, type SyncState } from '@/ui/navigation';
import { Avatar, cx, Icon, IconButton, Kbd } from '@/ui/primitives';

const COLLAPSED_KEY = 'sietch.sidebar.collapsed';

function isActive(url: string, href: string, exact = false): boolean {
    const path = url.split('?')[0];

    return exact ? path === href : path === href || path.startsWith(href + '/');
}

function ProjectItem({ node, url, collapsed, onToggle, projects }: { node: ProjectNode; url: string; collapsed: boolean; onToggle: () => void; projects: Project[] }) {
    const { project, depth, hasChildren } = node;
    const href = `/projects/${project.id}`;
    const drag = useDragSource(`project:${project.id}`, { type: 'project', id: project.id, label: project.name });
    const drop = useDropZone(`project-drop:${project.id}`, {
        accepts: (data) => (data.type === 'project' ? data.id !== project.id : data.type !== 'mailbox_rule'),
        zones: ['before', 'inside', 'after'],
        onDrop: (data, zone) => handleDrop(data, zone, project, projects),
    });

    return (
        <div ref={drop.setNodeRef} className="sx-side-node">
            {drop.zone === 'before' && <div className="sx-side-drop-line" />}
            <ContextMenu items={() => projectMenu(project)}>
                <SidebarItem
                    ref={drag.setNodeRef}
                    {...drag.dragProps}
                    href={href}
                    prefetch
                    label={project.name}
                    emoji={project.emoji}
                    dot={project.color}
                    depth={depth}
                    active={isActive(url, href)}
                    className={cx(drop.zone === 'inside' && 'is-drop-target', drag.isDragging && 'is-dragging', project.archived_at && 'is-archived')}
                    leading={
                        hasChildren ? (
                            <span
                                className="sx-side-twist"
                                role="button"
                                aria-label={collapsed ? 'Unterprojekte zeigen' : 'Unterprojekte verbergen'}
                                onClick={(event) => {
                                    event.preventDefault();
                                    event.stopPropagation();
                                    onToggle();
                                }}
                            >
                                <Icon name={collapsed ? 'chevron-right' : 'chevron-down'} size={12} />
                            </span>
                        ) : (
                            <span className="sx-side-twist" aria-hidden="true" />
                        )
                    }
                />
            </ContextMenu>
            {drop.zone === 'after' && <div className="sx-side-drop-line" />}
        </div>
    );
}

/** Dropping a project nests or reorders it; dropping tasks moves them into the project. */
function handleDrop(data: DragData, zone: 'before' | 'inside' | 'after', target: Project, projects: Project[]): void {
    if (data.type === 'task') {
        updateTasks(data.tasks, { project_id: target.id });

        return;
    }
    if (data.type === 'doc') {
        moveDoc(data.doc, { project_id: target.id, folder_id: null });

        return;
    }
    if (data.type === 'mail') {
        updateThreads(data.threads, { project_id: target.id });

        return;
    }
    if (data.type === 'doc_folder') {
        moveFolder(data.folder, { project_id: target.id, parent_id: null });

        return;
    }
    if (data.type !== 'project') {
        return;
    }
    const dragged = projects.find((project) => project.id === data.id);
    if (!dragged) {
        return;
    }
    if (zone === 'inside') {
        moveProject(dragged, target.id);

        return;
    }
    const siblings = projects.filter((project) => project.parent_id === target.parent_id && project.id !== dragged.id).sort((a, b) => a.position - b.position);
    const index = siblings.findIndex((project) => project.id === target.id);
    const neighbour = zone === 'before' ? siblings[index - 1] : siblings[index + 1];
    const position = neighbour ? (target.position + neighbour.position) / 2 : zone === 'before' ? target.position - 1 : target.position + 1;
    moveProject(dragged, target.parent_id, position);
}

function useSyncState(): SyncState {
    const status = useConnectionStatus();
    const [online, setOnline] = useState(typeof navigator === 'undefined' ? true : navigator.onLine);
    useEffect(() => {
        const update = () => setOnline(navigator.onLine);
        window.addEventListener('online', update);
        window.addEventListener('offline', update);

        return () => {
            window.removeEventListener('online', update);
            window.removeEventListener('offline', update);
        };
    }, []);

    if (!online || status === 'disconnected' || status === 'failed') {
        return 'offline';
    }

    return status === 'connected' ? 'synced' : 'syncing';
}

export function AppSidebar() {
    const { url, props } = usePage();
    const mailboxes = props.mailboxes ?? [];
    const projects = props.projects ?? [];
    const user = props.auth.user;
    const [collapsed, setCollapsed] = useState<Set<string>>(() => new Set(JSON.parse(localStorage.getItem(COLLAPSED_KEY) ?? '[]')));
    const [showArchived, setShowArchived] = useState(false);
    const sync = useSyncState();
    const createContext = useNewEntityContext();

    const visible = useMemo(() => projects.filter((project) => showArchived || !project.archived_at), [projects, showArchived]);
    const nodes = useMemo(() => projectTree(visible, collapsed), [visible, collapsed]);
    const hasArchived = projects.some((project) => project.archived_at);

    const toggle = (id: string) => {
        const next = new Set(collapsed);
        next.has(id) ? next.delete(id) : next.add(id);
        setCollapsed(next);
        localStorage.setItem(COLLAPSED_KEY, JSON.stringify([...next]));
    };

    const rootDrop = useDropZone('project-root', {
        accepts: (data) => data.type === 'project',
        zones: ['inside'],
        onDrop: (data) => {
            const project = data.type === 'project' ? projects.find((item) => item.id === data.id) : undefined;
            if (project?.parent_id) {
                moveProject(project, null);
            }
        },
    });

    return (
        <nav className="sx-sidebar" aria-label="Hauptnavigation">
            <div className="sx-side-top">
                <DropdownMenu
                    trigger={
                        <button type="button" className="sx-side-ws">
                            <span className="sx-side-ws-mark" aria-hidden="true">
                                <LogoMark size={14} />
                            </span>
                            <span className="sx-side-ws-name">Sietch</span>
                            <Icon name="chevron-down" size={12} />
                        </button>
                    }
                    items={[
                        { type: 'label', label: user?.email ?? '' },
                        { label: 'Einstellungen', icon: 'settings', shortcut: 'mod+,', onSelect: () => router.visit('/settings/profile') },
                        { label: 'MCP und Agenten', icon: 'bot', onSelect: () => router.visit('/settings/integrations') },
                        { label: 'Hell / Dunkel', icon: 'sun', shortcut: 'mod+shift+l', onSelect: () => toggleTheme() },
                        { label: 'Tastenkürzel', icon: 'command', shortcut: '?', onSelect: () => setUi({ shortcuts: true }) },
                        { type: 'separator' },
                        { label: 'Abmelden', icon: 'log-out', onSelect: () => router.post('/logout') },
                    ]}
                />
                <span className="sx-side-top-actions">
                    <DropdownMenu align="end" items={newEntityEntries(createContext)} trigger={<IconButton icon="plus" label="Neu" size="sm" />} />
                    <Avatar name={user?.name ?? '?'} size={20} />
                </span>
            </div>
            <button type="button" className="sx-side-search" onClick={() => setUi({ palette: { open: true } })}>
                <Icon name="search" size={14} />
                <span>Suchen</span>
                <Kbd keys="mod+k" size="sm" />
            </button>
            <div className="sx-side-scroll">
                <div className="sx-side-section">
                    <SidebarItem href="/" icon="house" label="Übersicht" active={isActive(url, '/', true)} shortcut="G H" prefetch />
                    <SidebarItem href="/inbox" icon="inbox" label="Eingang" count={props.inboxCount} active={isActive(url, '/inbox')} shortcut="G I" prefetch />
                </div>
                <div className="sx-side-section">
                    <div className="sx-side-section-label">
                        <span>Aufgaben</span>
                    </div>
                    <SidebarItem href="/tasks/inbox" icon="inbox" label="Eingang" active={isActive(url, '/tasks/inbox')} prefetch />
                    <SidebarItem href="/tasks/today" icon="calendar" label="Heute" active={isActive(url, '/tasks/today')} shortcut="G T" prefetch />
                    <SidebarItem href="/tasks/upcoming" icon="calendar-days" label="Demnächst" active={isActive(url, '/tasks/upcoming')} shortcut="G U" prefetch />
                    <SidebarItem href="/tasks/all" icon="list-todo" label="Alle Aufgaben" active={isActive(url, '/tasks/all')} shortcut="G A" prefetch />
                    <SidebarItem href="/tags" icon="tag" label="Labels" active={isActive(url, '/tags')} prefetch />
                </div>
                <div className="sx-side-section">
                    <div className="sx-side-section-label">
                        <span>Mail</span>
                    </div>
                    {mailboxes.length === 0 ? (
                        <SidebarItem href="/settings/mailboxes" icon="plus" label="Postfach verbinden" active={false} />
                    ) : (
                        <>
                            <SidebarItem href="/mail/inbox" icon="inbox" label="Eingang" active={isActive(url, '/mail/inbox')} prefetch />
                            <SidebarItem href="/mail" icon="mail" label="Alle Mails" count={mailboxes.reduce((sum, mailbox) => sum + mailbox.unread_count, 0) || undefined} active={isActive(url, '/mail', true)} shortcut="G M" prefetch />
                            {mailboxes.length > 1 &&
                                [...mailboxes]
                                    .sort((a, b) => a.position - b.position)
                                    .map((mailbox) => (
                                        <SidebarItem key={mailbox.id} href={`/mail/mailboxes/${mailbox.id}`} icon="mail" label={mailbox.name} count={mailbox.unread_count || undefined} active={isActive(url, `/mail/mailboxes/${mailbox.id}`)} depth={1} prefetch />
                                    ))}
                        </>
                    )}
                </div>
                <div className="sx-side-section">
                    <div className="sx-side-section-label">
                        <span>Docs</span>
                    </div>
                    <SidebarItem href="/docs/inbox" icon="inbox" label="Eingang" active={isActive(url, '/docs/inbox')} prefetch />
                    <SidebarItem href="/docs" icon="notebook" label="Docs" active={isActive(url, '/docs') && !isActive(url, '/docs/inbox')} shortcut="G N" prefetch />
                </div>
                <div className="sx-side-section" ref={rootDrop.setNodeRef}>
                    <div className={cx('sx-side-section-label', rootDrop.zone && 'is-drop-target')}>
                        <span>Projekte</span>
                        <span className="sx-side-section-actions">
                            {hasArchived && (
                                <button type="button" aria-label={showArchived ? 'Archivierte ausblenden' : 'Archivierte zeigen'} title={showArchived ? 'Archivierte ausblenden' : 'Archivierte zeigen'} onClick={() => setShowArchived(!showArchived)}>
                                    <Icon name="archive" size={12} />
                                </button>
                            )}
                            <button type="button" aria-label="Neues Projekt" title="Neues Projekt" onClick={() => setUi({ projectDialog: {} })}>
                                <Icon name="plus" size={12} />
                            </button>
                        </span>
                    </div>
                    {nodes.length === 0 && (
                        <button type="button" className="sx-side-empty" onClick={() => setUi({ projectDialog: {} })}>
                            Erstes Projekt anlegen
                        </button>
                    )}
                    {nodes.map((node) => (
                        <ProjectItem key={node.project.id} node={node} url={url} collapsed={collapsed.has(node.project.id)} onToggle={() => toggle(node.project.id)} projects={projects} />
                    ))}
                </div>
            </div>
            <div className="sx-side-bottom">
                <SyncIndicator state={sync} label={sync === 'synced' ? 'Live' : undefined} />
                <span className="sx-side-bottom-actions">
                    <IconButton icon="trash-2" label="Papierkorb" shortcut="G X" size="sm" onClick={() => router.visit('/trash')} />
                    <IconButton icon="settings" label="Einstellungen" shortcut="G S" size="sm" onClick={() => router.visit('/settings/profile')} />
                </span>
            </div>
        </nav>
    );
}
