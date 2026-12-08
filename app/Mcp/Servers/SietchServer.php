<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\Account\WhoAmI;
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
#[Version('0.1.0')]
#[Instructions(<<<'MARKDOWN'
    Sietch is the user's self-hosted organizer (tasks now; mail, calendar, notes, contacts and documents later).

    Model:
    - Projects nest without limit. Every entity sits in at most one project and also counts towards all ancestor projects, so filtering a parent project includes its subprojects.
    - Tasks have a key like TSK-12 (use it or the ULID everywhere), a status (backlog, todo, progress, waiting, done, canceled), a priority (none, low, medium, high, urgent), optional due date/time, start date, duration, markdown description, subtasks, labels (tags), comments and a change history.
    - Tasks without a project are in the inbox.
    - Labels are global or belong to a project; project labels only fit tasks inside that project's subtree.
    - Recurring tasks move to their next date when completed.

    Working style:
    - Call whoami first to know today's date and time zone before setting dates.
    - Use projects_list and tags_list to resolve names; project and label arguments accept IDs or exact names.
    - The user sees every change live, attributed to this client, and can undo it. Prefer small, explicit changes and report what you changed with task keys.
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
    ];

    protected array $resources = [];

    protected array $prompts = [];
}
