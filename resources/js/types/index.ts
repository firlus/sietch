export type LabelColor = 'gray' | 'red' | 'orange' | 'yellow' | 'green' | 'teal' | 'blue' | 'violet' | 'pink';

export const LABEL_COLORS: LabelColor[] = ['gray', 'red', 'orange', 'yellow', 'green', 'teal', 'blue', 'violet', 'pink'];

export type TaskStatus = 'backlog' | 'todo' | 'progress' | 'waiting' | 'done' | 'canceled';

export const TASK_STATUSES: TaskStatus[] = ['backlog', 'todo', 'progress', 'waiting', 'done', 'canceled'];

export type Priority = 'none' | 'low' | 'medium' | 'high' | 'urgent';

/** Order used by menus and the 1–4 / 0 shortcuts: urgent first. */
export const PRIORITIES: Priority[] = ['urgent', 'high', 'medium', 'low', 'none'];

export type AuthUser = {
    id: number;
    name: string;
    email: string;
    is_super_admin: boolean;
    task_layout: TaskLayout;
};

export type TaskLayout = 'list' | 'board';

export type Project = {
    id: string;
    parent_id: string | null;
    name: string;
    emoji: string | null;
    /** A label color key or a custom "#rrggbb" value. */
    color: string;
    /** Default task view of the project; null follows the user setting. */
    task_layout: TaskLayout | null;
    position: number;
    archived_at: string | null;
    open_task_count: number;
};

export type EntityType = 'task' | 'doc' | 'project' | 'mail';

export type Doc = {
    id: string;
    title: string;
    project_id: string | null;
    folder_id: string | null;
    position: number;
    tag_ids: string[];
    excerpt: string;
    body?: string;
    comment_count: number;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
    project_path?: string | null;
};

export type DocFolder = {
    id: string;
    name: string;
    project_id: string | null;
    parent_id: string | null;
    position: number;
};

/** A subproject shown as a folder in its parent's docs tree. */
export type DocProjectFolder = { id: string; project_id: string; parent_project_id: string | null; name: string; emoji: string | null; color: string; position: number };

/** Folders and docs of one project root (or the inbox), flat; `projects` are subproject folders. */
export type DocTreeData = { folders: DocFolder[]; docs: Doc[]; projects?: DocProjectFolder[] };

/** A linkable entity as presented by App\Support\Entities::present(). */
export type EntityRef = {
    type: EntityType;
    id: string;
    title: string;
    subtitle: string | null;
    url: string;
    icon: string;
    closed: boolean;
    trashed: boolean;
};

/** An entity connected to the open one; link_ids are the removable manual links. */
export type LinkedEntity = EntityRef & { kinds: Array<'mention' | 'related' | 'created_from'>; link_ids: string[] };

/** Resolved mention tokens, keyed by "type:id". */
export type MentionMap = Record<string, EntityRef>;

export type Tag = {
    id: string;
    name: string;
    color: string;
    /** Null means a global tag; otherwise the tag belongs to this project's subtree. */
    project_id: string | null;
};

export type Task = {
    id: string;
    title: string;
    description: string | null;
    status: TaskStatus;
    priority: Priority;
    project_id: string | null;
    parent_id: string | null;
    due_date: string | null;
    due_time: string | null;
    start_date: string | null;
    duration_minutes: number | null;
    recurrence_rule: string | null;
    recurrence_label: string | null;
    recurrence_mode: 'fixed' | 'after_completion';
    position: number;
    tag_ids: string[];
    subtask_count: number;
    subtask_done_count: number;
    comment_count: number;
    completed_at: string | null;
    created_at: string;
    updated_at: string;
};

export type Actor = {
    type: 'user' | 'agent' | 'system';
    name: string;
};

export type Comment = {
    id: string;
    body: string;
    actor: Actor;
    created_at: string;
};

export type Activity = {
    id: string;
    event: string;
    changes: Record<string, { from: unknown; to: unknown }> | null;
    actor: Actor;
    created_at: string;
};

export type SharedProps = {
    appName: string;
    auth: { user: AuthUser | null };
    instance: { registrationOpen: boolean };
    /** Only present inside the authenticated workspace. */
    projects?: Project[];
    tags?: Tag[];
    mailboxes?: MailboxSummary[];
    inboxCount?: number;
};

/** A mailbox as the sidebar and pickers see it. */
export type MailboxSummary = {
    id: string;
    name: string;
    email: string;
    project_id: string | null;
    position: number;
    unread_count: number;
};

export type MailEncryption = 'ssl' | 'starttls' | 'none';

/** A mailbox on the settings page (never with passwords). */
export type MailboxSettings = MailboxSummary & {
    from_name: string | null;
    imap_host: string;
    imap_port: number;
    imap_encryption: MailEncryption;
    imap_username: string;
    smtp_host: string;
    smtp_port: number;
    smtp_encryption: MailEncryption;
    smtp_username: string | null;
    sync_enabled: boolean;
    last_synced_at: string | null;
    last_error: string | null;
};

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
        flashDataType: { toast?: { title: string; tone?: 'neutral' | 'success' | 'danger' | 'warning' | 'info'; description?: string }; created?: string };
    }
}
