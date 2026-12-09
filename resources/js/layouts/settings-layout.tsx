import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from './app-layout';
import { Tabs, ViewHeader } from '@/ui/navigation';

export default function SettingsLayout({ title, active, children }: { title: string; active: 'profile' | 'mailboxes' | 'integrations' | 'instance'; children: ReactNode }) {
    const { auth } = usePage().props;
    const tabs = [
        { value: 'profile', label: 'Profil', href: '/settings/profile' },
        { value: 'mailboxes', label: 'Postfächer', href: '/settings/mailboxes' },
        { value: 'integrations', label: 'MCP und Agenten', href: '/settings/integrations' },
        ...(auth.user?.is_super_admin ? [{ value: 'instance', label: 'Instanz', href: '/settings/instance' }] : []),
    ];

    return (
        <AppLayout title={title}>
            <ViewHeader icon="settings" crumbs={['Einstellungen', title]}>
                <Tabs tabs={tabs} value={active} />
            </ViewHeader>
            <div className="sx-page">
                <div className="sx-page-narrow">{children}</div>
            </div>
        </AppLayout>
    );
}
