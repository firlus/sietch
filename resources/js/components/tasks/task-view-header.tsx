import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { useShortcuts } from '@/lib/shortcuts';
import { setUi } from '@/lib/ui-store';
import { PRIORITIES, TASK_STATUSES } from '@/types';
import { DropdownMenu, type MenuEntry } from '@/ui/menu';
import { FilterChip, SegmentedControl, ViewHeader } from '@/ui/navigation';
import { Button, IconButton, LabelDot, PRIORITY_LABELS, PriorityIcon, STATUS_LABELS, StatusIcon } from '@/ui/primitives';
import type { IconName } from '@/ui/icons';
import type { GroupBy } from './task-list';

export type TaskFilters = { status?: string; priority?: string; tags?: string; due?: string; search?: string };

const DUE_LABELS: Record<string, string> = { overdue: 'Überfällig', today: 'Heute und überfällig', week: 'Diese Woche', upcoming: 'Nächste 14 Tage', none: 'Ohne Datum', any: 'Mit Datum' };
const GROUP_LABELS: Record<GroupBy, string> = { status: 'Status', priority: 'Priorität', due: 'Fälligkeit', project: 'Projekt', none: 'Keine' };

/** Changes query parameters of the current view, keeping everything else. */
export function visitWithParams(changes: Record<string, string | null>, only: string[] = ['tasks', 'filters', 'layout', 'group', 'includeSubprojects']): void {
    const url = new URL(window.location.href);
    for (const [key, value] of Object.entries(changes)) {
        if (value === null || value === '') {
            url.searchParams.delete(key);
        } else {
            url.searchParams.set(key, value);
        }
    }
    router.visit(url.pathname + url.search, { preserveState: true, preserveScroll: true, replace: true, only });
}

function toggleValue(list: string | undefined, value: string): string | null {
    const values = new Set((list ?? '').split(',').filter(Boolean));
    values.has(value) ? values.delete(value) : values.add(value);

    return values.size ? [...values].join(',') : null;
}

export function TaskViewHeader({
    crumbs,
    icon,
    lead,
    filters,
    layout,
    groupBy,
    count,
    extraMenu,
    includeSubprojects,
    newDefaults,
}: {
    crumbs: ReactNode[];
    icon?: IconName;
    lead?: ReactNode;
    filters: TaskFilters;
    layout: 'list' | 'board';
    groupBy: GroupBy;
    count: number;
    extraMenu?: MenuEntry[];
    includeSubprojects?: boolean;
    newDefaults: Record<string, unknown>;
}) {
    const tags = usePage().props.tags ?? [];
    const [searching, setSearching] = useState(!!filters.search);
    const [search, setSearch] = useState(filters.search ?? '');
    const searchRef = useRef<HTMLInputElement>(null);
    const [filterOpen, setFilterOpen] = useState(false);

    useEffect(() => {
        if (searching) {
            searchRef.current?.focus();
        }
    }, [searching]);

    useShortcuts([
        { id: 'view-list', keys: 'v l', label: 'Als Liste', group: 'Ansicht', run: () => visitWithParams({ layout: null }) },
        { id: 'view-board', keys: 'v b', label: 'Als Board', group: 'Ansicht', run: () => visitWithParams({ layout: 'board' }) },
        { id: 'view-filter', keys: 'f', label: 'Filter hinzufügen', group: 'Ansicht', run: () => setFilterOpen(true) },
        { id: 'view-search', keys: '/', label: 'In der Ansicht suchen', group: 'Ansicht', run: () => setSearching(true) },
    ]);

    const filterItems: MenuEntry[] = [
        { label: 'Status', icon: 'circle-check', items: TASK_STATUSES.map((status) => ({ label: STATUS_LABELS[status], lead: <StatusIcon status={status} />, checked: (filters.status ?? '').split(',').includes(status), onSelect: () => visitWithParams({ status: toggleValue(filters.status === 'open' || filters.status === 'all' ? '' : filters.status, status) }) })) },
        { label: 'Priorität', icon: 'sliders-horizontal', items: PRIORITIES.map((priority) => ({ label: PRIORITY_LABELS[priority], lead: <PriorityIcon priority={priority} />, checked: (filters.priority ?? '').split(',').includes(priority), onSelect: () => visitWithParams({ priority: toggleValue(filters.priority, priority) }) })) },
        { label: 'Fälligkeit', icon: 'calendar-days', items: Object.entries(DUE_LABELS).map(([value, label]) => ({ label, checked: filters.due === value, onSelect: () => visitWithParams({ due: filters.due === value ? null : value }) })) },
        { label: 'Label', icon: 'tag', items: tags.length ? tags.map((tag) => ({ label: tag.name, lead: <LabelDot color={tag.color} />, checked: (filters.tags ?? '').split(',').includes(tag.id), onSelect: () => visitWithParams({ tags: toggleValue(filters.tags, tag.id) }) })) : [{ label: 'Noch keine Labels', disabled: true }] },
        { type: 'separator' },
        { label: 'Erledigte zeigen', icon: 'circle-check', checked: filters.status === 'all', onSelect: () => visitWithParams({ status: filters.status === 'all' ? null : 'all' }) },
    ];

    const displayItems: MenuEntry[] = [
        { type: 'label', label: 'Gruppieren nach' },
        ...(Object.keys(GROUP_LABELS) as GroupBy[]).map((value) => ({ label: GROUP_LABELS[value], checked: groupBy === value, onSelect: () => visitWithParams({ group: value }) })),
        ...(includeSubprojects !== undefined
            ? [{ type: 'separator' as const }, { label: 'Unterprojekte einbeziehen', checked: includeSubprojects, onSelect: () => visitWithParams({ subprojects: includeSubprojects ? '0' : null }) }]
            : []),
        ...(extraMenu ?? []),
    ];

    const chips: ReactNode[] = [];
    if (filters.status && filters.status !== 'open') {
        chips.push(<FilterChip key="status" icon="circle-check" label="Status" value={filters.status === 'all' ? 'Alle' : filters.status === 'closed' ? 'Abgeschlossen' : filters.status.split(',').map((value) => STATUS_LABELS[value as keyof typeof STATUS_LABELS] ?? value).join(', ')} onRemove={() => visitWithParams({ status: null })} />);
    }
    if (filters.priority) {
        chips.push(<FilterChip key="priority" icon="sliders-horizontal" label="Priorität" value={filters.priority.split(',').map((value) => PRIORITY_LABELS[value as keyof typeof PRIORITY_LABELS] ?? value).join(', ')} onRemove={() => visitWithParams({ priority: null })} />);
    }
    if (filters.due) {
        chips.push(<FilterChip key="due" icon="calendar-days" label="Fällig" value={DUE_LABELS[filters.due] ?? filters.due} onRemove={() => visitWithParams({ due: null })} />);
    }
    if (filters.tags) {
        chips.push(<FilterChip key="tags" icon="tag" label="Label" operator="hat" value={filters.tags.split(',').map((id) => tags.find((tag) => tag.id === id)?.name ?? '?').join(', ')} onRemove={() => visitWithParams({ tags: null })} />);
    }

    return (
        <ViewHeader
            crumbs={crumbs}
            icon={icon}
            lead={lead}
            count={count}
            actions={
                <>
                    <SegmentedControl
                        size="sm"
                        value={layout}
                        onChange={(value) => visitWithParams({ layout: value === 'list' ? null : value })}
                        options={[
                            { value: 'list', icon: 'list', title: 'Liste', shortcut: 'V L' },
                            { value: 'board', icon: 'square-kanban', title: 'Board', shortcut: 'V B' },
                        ]}
                    />
                    <DropdownMenu align="end" items={displayItems} trigger={<IconButton icon="sliders-horizontal" label="Anzeige" size="sm" />} />
                    <Button variant="primary" size="sm" icon="plus" shortcut="C" onClick={() => setUi({ newTask: { defaults: newDefaults } })}>
                        Aufgabe
                    </Button>
                </>
            }
        >
            <DropdownMenu open={filterOpen} onOpenChange={setFilterOpen} items={filterItems} trigger={<Button variant="ghost" size="sm" icon="list-filter" shortcut="F">Filter</Button>} />
            {chips}
            {searching ? (
                <input
                    ref={searchRef}
                    className="sx-view-search"
                    placeholder="In dieser Ansicht suchen…"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            visitWithParams({ q: search.trim() || null });
                        } else if (event.key === 'Escape') {
                            setSearch('');
                            setSearching(false);
                            visitWithParams({ q: null });
                        }
                    }}
                    onBlur={() => !search && setSearching(false)}
                />
            ) : null}
        </ViewHeader>
    );
}
