<?php

namespace App\Mcp\Tools\Mails;

use App\Actions\Mail\CreateTaskFromMail;
use App\Mcp\Tools\SietchTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('mails_create_task')]
#[Description('Create a task from a mail in one step: title defaults to the subject without Re:/Fwd:, the project to the mail\'s project (else the inbox); the description mentions the mail with a short quote, and task and mail are linked ("created_from").')]
class CreateTaskFromMailTool extends SietchTool
{
    public function handle(Request $request, CreateTaskFromMail $createTask): Response
    {
        $user = $this->user($request);
        $mail = $this->findMail($user, $request->get('mail'));
        $input = $this->resolveProjectArgument($user, array_intersect_key($request->all(), array_flip(['title', 'due_date', 'priority', 'description_append'])) + ($request->get('project') !== null ? ['project_id' => $request->get('project')] : []));
        $task = $createTask->handle($this->actor($request), $mail, $input);

        return $this->json($this->presentTask($task->refresh()));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'mail' => $schema->string()->description('Mail ULID.')->required(),
            'title' => $schema->string(),
            'project' => $schema->string()->description('Project ID or exact name; default: the mail\'s project.'),
            'due_date' => $schema->string()->description('YYYY-MM-DD.'),
            'priority' => $schema->string()->enum(['none', 'low', 'medium', 'high', 'urgent']),
            'description_append' => $schema->string()->description('Markdown added below the quote.'),
        ];
    }
}
