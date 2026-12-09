import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, type ReactNode } from 'react';
import { AppSidebar } from '@/components/app-sidebar';
import { CommandPalette } from '@/components/command-palette';
import { ComposeDialog } from '@/components/mail/compose-dialog';
import { DatePickerDialog } from '@/components/date-picker-dialog';
import { FolderDialog } from '@/components/folder-dialog';
import { DeleteProjectDialog } from '@/components/delete-project-dialog';
import { NewTaskDialog } from '@/components/new-task-dialog';
import { ProjectDialog } from '@/components/project-dialog';
import { SequenceHint, ShortcutSheet } from '@/components/shortcut-sheet';
import { DndProvider } from '@/lib/dnd';
import { useShortcuts, type Shortcut } from '@/lib/shortcuts';
import { toggleTheme } from '@/lib/theme';
import { getUi, setUi, useUi } from '@/lib/ui-store';
import { redo, undo } from '@/lib/undo';
import { toast, ToastHost, TooltipProvider } from '@/ui/overlays';
import { cx } from '@/ui/primitives';

const go = (href: string) => () => router.visit(href);

/** Global shortcuts (design system: "Tastatur › Global" and "Navigation"). */
const GLOBAL_SHORTCUTS: Shortcut[] = [
    { id: 'palette', keys: 'mod+k', label: 'Suchen und Befehle', group: 'Global', allowInInput: true, run: () => setUi({ palette: { open: !getUi().palette.open } }) },
    { id: 'quick-add', keys: 'q', label: 'Schnell erfassen', group: 'Global', run: () => setUi({ newTask: { defaults: {} } }) },
    { id: 'new', keys: 'c', label: 'Neu im aktuellen Bereich', group: 'Global', run: () => (getUi().createHere ? getUi().createHere!() : setUi({ newTask: { defaults: {} } })) },
    { id: 'help', keys: '?', label: 'Alle Tastenkürzel', group: 'Global', run: () => setUi({ shortcuts: true }) },
    { id: 'undo', keys: 'mod+z', label: 'Rückgängig', group: 'Global', run: () => undo() },
    { id: 'redo', keys: 'mod+shift+z', label: 'Wiederholen', group: 'Global', run: () => redo() },
    { id: 'sidebar', keys: 'mod+\\', label: 'Sidebar ein- und ausklappen', group: 'Global', run: () => setUi({ sidebarCollapsed: !getUi().sidebarCollapsed }) },
    { id: 'theme', keys: 'mod+shift+l', label: 'Hell / Dunkel', group: 'Global', run: () => toggleTheme() },
    { id: 'settings', keys: 'mod+,', label: 'Einstellungen', group: 'Global', run: go('/settings/profile') },
    { id: 'back', keys: 'mod+[', label: 'Zurück', group: 'Global', run: () => window.history.back() },
    { id: 'forward', keys: 'mod+]', label: 'Vor', group: 'Global', run: () => window.history.forward() },
    { id: 'go-home', keys: 'g h', label: 'Übersicht', group: 'Navigation', run: go('/') },
    { id: 'go-inbox', keys: 'g i', label: 'Eingang', group: 'Navigation', run: go('/inbox') },
    { id: 'go-today', keys: 'g t', label: 'Heute', group: 'Navigation', run: go('/tasks/today') },
    { id: 'go-upcoming', keys: 'g u', label: 'Demnächst', group: 'Navigation', run: go('/tasks/upcoming') },
    { id: 'go-all', keys: 'g a', label: 'Alle Aufgaben', group: 'Navigation', run: go('/tasks/all') },
    { id: 'go-mail', keys: 'g m', label: 'Mail', group: 'Navigation', run: go('/mail') },
    { id: 'go-docs', keys: 'g n', label: 'Docs', group: 'Navigation', run: go('/docs') },
    { id: 'go-trash', keys: 'g x', label: 'Papierkorb', group: 'Navigation', run: go('/trash') },
    { id: 'go-projects', keys: 'g j', label: 'Projekte (Suche)', group: 'Navigation', run: () => setUi({ palette: { open: true, query: 'j: ' } }) },
    { id: 'go-settings', keys: 'g s', label: 'Einstellungen', group: 'Navigation', run: go('/settings/profile') },
];

/** The workspace shell: sidebar, one rounded panel, optional detail panel, and all global overlays. */
export default function AppLayout({ title, children, detail }: { title: string; children: ReactNode; detail?: ReactNode }) {
    const collapsed = useUi((ui) => ui.sidebarCollapsed);
    const { flash } = usePage();

    useShortcuts(GLOBAL_SHORTCUTS);

    useEffect(() => {
        if (flash?.toast) {
            toast({ title: flash.toast.title, description: flash.toast.description, tone: flash.toast.tone });
        }
    }, [flash?.toast]);

    return (
        <TooltipProvider>
            <DndProvider>
                <Head title={title} />
                <div className={cx('sx-shell', collapsed && 'is-sidebar-collapsed')}>
                    {!collapsed && <AppSidebar />}
                    <main className="sx-panel">
                        <div className="sx-panel-main">{children}</div>
                        {detail && <aside className="sx-panel-detail">{detail}</aside>}
                    </main>
                </div>
                <CommandPalette />
                <ShortcutSheet />
                <SequenceHint />
                <ProjectDialog />
                <DeleteProjectDialog />
                <DatePickerDialog />
                <NewTaskDialog />
                <FolderDialog />
                <ComposeDialog />
                <ToastHost />
            </DndProvider>
        </TooltipProvider>
    );
}
