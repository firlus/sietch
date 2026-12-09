<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\Account\WhoAmI;
use App\Mcp\Tools\Docs\AddDocComment;
use App\Mcp\Tools\Docs\CreateDocTool;
use App\Mcp\Tools\Docs\DeleteDocTool;
use App\Mcp\Tools\Docs\GetDoc;
use App\Mcp\Tools\Docs\ListDocs;
use App\Mcp\Tools\Docs\RestoreDocTool;
use App\Mcp\Tools\Docs\UpdateDocTool;
use App\Mcp\Tools\Folders\CreateFolderTool;
use App\Mcp\Tools\Folders\DeleteFolderTool;
use App\Mcp\Tools\Folders\ListFolders;
use App\Mcp\Tools\Folders\UpdateFolderTool;
use App\Mcp\Tools\Links\CreateLinkTool;
use App\Mcp\Tools\Links\DeleteLinkTool;
use App\Mcp\Tools\Links\ListLinks;
use App\Mcp\Tools\Mailboxes\CreateMailboxTool;
use App\Mcp\Tools\Mailboxes\DeleteMailboxTool;
use App\Mcp\Tools\Mailboxes\ListMailboxes;
use App\Mcp\Tools\Mailboxes\SyncMailboxTool;
use App\Mcp\Tools\Mailboxes\UpdateMailboxTool;
use App\Mcp\Tools\MailboxRules\ApplyMailboxRulesTool;
use App\Mcp\Tools\MailboxRules\CreateMailboxRuleTool;
use App\Mcp\Tools\MailboxRules\DeleteMailboxRuleTool;
use App\Mcp\Tools\MailboxRules\ListMailboxRules;
use App\Mcp\Tools\MailboxRules\MoveMailboxRuleTool;
use App\Mcp\Tools\MailboxRules\UpdateMailboxRuleTool;
use App\Mcp\Tools\Mails\AddMailComment;
use App\Mcp\Tools\Mails\CreateTaskFromMailTool;
use App\Mcp\Tools\Mails\DeleteMailTool;
use App\Mcp\Tools\Mails\ForwardMailTool;
use App\Mcp\Tools\Mails\GetMail;
use App\Mcp\Tools\Mails\ListMails;
use App\Mcp\Tools\Mails\ReplyMailTool;
use App\Mcp\Tools\Mails\RestoreMailTool;
use App\Mcp\Tools\Mails\SendMailTool;
use App\Mcp\Tools\Mails\UpdateMailTool;
use App\Mcp\Tools\Projects\CreateProjectTool;
use App\Mcp\Tools\Projects\DeleteProjectTool;
use App\Mcp\Tools\Projects\ListProjects;
use App\Mcp\Tools\Projects\UpdateProjectTool;
use App\Mcp\Tools\Tags\CreateTagTool;
use App\Mcp\Tools\Tags\DeleteTagTool;
use App\Mcp\Tools\Tags\ListTags;
use App\Mcp\Tools\Tags\UpdateTagTool;
use App\Mcp\Tools\Tasks\AddTaskComment;
use App\Mcp\Tools\Tasks\CompleteTaskTool;
use App\Mcp\Tools\Tasks\CreateTaskTool;
use App\Mcp\Tools\Tasks\DeleteTaskTool;
use App\Mcp\Tools\Tasks\GetTask;
use App\Mcp\Tools\Tasks\ListTasks;
use App\Mcp\Tools\Tasks\ReopenTaskTool;
use App\Mcp\Tools\Tasks\RestoreTaskTool;
use App\Mcp\Tools\Tasks\UpdateTaskTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The one MCP server of Sietch. Every entity type adds its tools here.
 */
#[Name('Sietch')]
#[Version('0.5.0')]
#[Instructions(<<<'MARKDOWN'
    Sietch is the user's self-hosted organizer (tasks, docs and mail now; calendar, contacts and files later).

    Model:
    - Projects nest without limit. Every entity sits in at most one project and also counts towards all ancestor projects, so filtering a parent project includes its subprojects.
    - Tasks are referenced by ULID or exact title (like docs and projects; ambiguous titles return the candidates), have a status (backlog, todo, progress, waiting, done, canceled), a priority (none, low, medium, high, urgent), optional due date/time, start date, duration, markdown description, subtasks, labels (tags), comments and a change history.
    - Tasks without a project are in the inbox.
    - Labels are global or belong to a project; project labels only fit tasks inside that project's subtree.
    - Recurring tasks move to their next date when completed.
    - Docs are markdown documents with a title, labels and comments. Like tasks they sit in at most one project (otherwise the inbox). Folders nest without limit; a doc in a folder always has the folder's project. Use folders_list to see a project's tree and docs_update with append to add to a long doc.
    - Deleting tasks, docs or folders moves them to the trash for 30 days.
    - Mailboxes are connected IMAP/SMTP accounts with a display name and an optional default project (mailboxes_list, mailboxes_create, mailboxes_update, mailboxes_delete, mailboxes_sync). Passwords are write-only.
    - Each mailbox has ordered project rules (mailbox_rules_*): sender or recipient address or *@domain → project; the first match wins, then the conversation's project, then the mailbox default, else the inbox. Mails moved by hand (mails_update with project_id) are never reassigned by rules.
    - Mails are synced from the mailboxes every minute. Like tasks they sit in at most one project (otherwise the inbox), have labels, comments, history and links; mails of one conversation share a thread_key. mails_list shows the inbox (not archived) by default; mails_update moves, labels, marks read or archives (synced back to the server). mails_send, mails_reply and mails_forward send immediately over the mailbox's SMTP; never send without the user's explicit request. mails_create_task turns a mail into a linked task.

    Mentions and links:
    - In task descriptions, comments and doc bodies, mention entities as [[task:ULID]], [[doc:ULID]], [[mail:ULID]] or [[project:ULID]] (optionally [[doc:ULID|label]]). Shorthands [[task:Exact title]], [[doc:Exact title]] and [[project:Name]] are resolved on save.
    - Every mention links the two entities; links_list shows all connections of an entity in both directions. links_create links entities without a mention.

    Working style:
    - Call whoami first to know today's date and time zone before setting dates.
    - Use projects_list and tags_list to resolve names; project and label arguments accept IDs or exact names.
    - The user sees every change live, attributed to this client, and can undo it. Prefer small, explicit changes and report what you changed with task titles.
    MARKDOWN)]
class SietchServer extends Server
{
    protected array $tools = [
        WhoAmI::class,
        ListProjects::class,
        CreateProjectTool::class,
        UpdateProjectTool::class,
        DeleteProjectTool::class,
        ListTags::class,
        CreateTagTool::class,
        UpdateTagTool::class,
        DeleteTagTool::class,
        ListTasks::class,
        GetTask::class,
        CreateTaskTool::class,
        UpdateTaskTool::class,
        CompleteTaskTool::class,
        ReopenTaskTool::class,
        DeleteTaskTool::class,
        RestoreTaskTool::class,
        AddTaskComment::class,
        ListDocs::class,
        GetDoc::class,
        CreateDocTool::class,
        UpdateDocTool::class,
        DeleteDocTool::class,
        RestoreDocTool::class,
        AddDocComment::class,
        ListFolders::class,
        CreateFolderTool::class,
        UpdateFolderTool::class,
        DeleteFolderTool::class,
        ListLinks::class,
        CreateLinkTool::class,
        DeleteLinkTool::class,
        ListMailboxes::class,
        CreateMailboxTool::class,
        UpdateMailboxTool::class,
        DeleteMailboxTool::class,
        SyncMailboxTool::class,
        ListMailboxRules::class,
        CreateMailboxRuleTool::class,
        UpdateMailboxRuleTool::class,
        DeleteMailboxRuleTool::class,
        MoveMailboxRuleTool::class,
        ApplyMailboxRulesTool::class,
        ListMails::class,
        GetMail::class,
        UpdateMailTool::class,
        DeleteMailTool::class,
        RestoreMailTool::class,
        AddMailComment::class,
        SendMailTool::class,
        ReplyMailTool::class,
        ForwardMailTool::class,
        CreateTaskFromMailTool::class,
    ];

    protected array $resources = [];

    protected array $prompts = [];
}
