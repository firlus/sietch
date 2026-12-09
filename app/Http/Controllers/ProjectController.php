<?php

namespace App\Http\Controllers;

use App\Actions\Projects\ArchiveProject;
use App\Actions\Projects\CreateProject;
use App\Actions\Projects\DeleteProject;
use App\Actions\Projects\MoveProject;
use App\Actions\Projects\UpdateProject;
use App\Enums\TaskStatus;
use App\Events\EntityChanged;
use App\Http\Resources\DocResource;
use App\Http\Resources\ProjectResource;
use App\Http\Resources\TaskResource;
use App\Models\Doc;
use App\Models\Mail;
use App\Models\Project;
use App\Models\Task;
use App\Support\Actor;
use App\Support\DocPage;
use App\Support\MailListPage;
use App\Support\ProjectPaths;
use App\Support\TaskFilters;
use App\Support\TaskListPage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    /**
     * Project overview: one card per entity type for the project and its subprojects.
     * The full task list lives in the tab "Aufgaben".
     */
    public function show(Request $request, Project $project): Response
    {
        return Inertia::render('projects/show', [
            ...$this->header($project),
            'overview' => Inertia::live(fn () => $this->overview($project), on: EntityChanged::NAME, channel: new PrivateChannel('projects.'.$project->id), throttle: 500),
            'openTask' => TaskListPage::openTaskProp($request),
        ]);
    }

    public function tasks(Request $request, Project $project): Response
    {
        return Inertia::render('tasks/index', [
            ...$this->header($project),
            ...TaskListPage::props($request, 'project', [], $project),
        ]);
    }

    public function mail(Request $request, Project $project): Response
    {
        return Inertia::render('mail/index', [
            ...$this->header($project),
            ...MailListPage::props($request, 'project', ['project' => $project]),
        ]);
    }

    public function docs(Request $request, Project $project): Response
    {
        return Inertia::render('projects/docs', [
            ...$this->header($project),
            ...DocPage::project($request->user(), $project, $request->query('doc')),
        ]);
    }

    public function store(Request $request, CreateProject $createProject): RedirectResponse
    {
        $project = $createProject->handle(Actor::user($request->user()), $request->only('name', 'emoji', 'color', 'parent_id'));

        return $request->boolean('open') ? redirect()->route('projects.show', $project) : back();
    }

    public function update(Request $request, Project $project, UpdateProject $updateProject): RedirectResponse
    {
        $updateProject->handle(Actor::user($request->user()), $project, $request->only('name', 'emoji', 'color', 'task_layout'));

        return back();
    }

    public function move(Request $request, Project $project, MoveProject $moveProject): RedirectResponse
    {
        $data = $request->validate([
            'parent_id' => ['nullable', 'string'],
            'position' => ['nullable', 'numeric'],
        ]);

        $moveProject->handle(Actor::user($request->user()), $project, $data['parent_id'] ?? null, isset($data['position']) ? (float) $data['position'] : null);

        return back();
    }

    public function archive(Request $request, Project $project, ArchiveProject $archiveProject): RedirectResponse
    {
        $archiveProject->handle(Actor::user($request->user()), $project, $request->boolean('archived', true));

        return back();
    }

    public function destroy(Request $request, Project $project, DeleteProject $deleteProject): RedirectResponse
    {
        $data = $request->validate(['mode' => ['sometimes', Rule::in([DeleteProject::MODE_LIFT, DeleteProject::MODE_CASCADE])]]);
        $parentId = $project->parent_id;

        $deleteProject->handle(Actor::user($request->user()), $project, $data['mode'] ?? DeleteProject::MODE_LIFT);

        return $parentId ? redirect()->route('projects.show', $parentId) : redirect()->route('home');
    }

    /**
     * @return array<string, mixed>
     */
    private function header(Project $project): array
    {
        return [
            'project' => ProjectResource::make($project)->resolve(),
            'breadcrumbs' => $project->ancestors()->map(fn (Project $ancestor) => ['id' => $ancestor->id, 'name' => $ancestor->name, 'emoji' => $ancestor->emoji, 'color' => $ancestor->color])->all(),
        ];
    }

    /**
     * Per entity type: counts and the most relevant items. Only tasks exist so far;
     * later entity types add their own section here.
     *
     * @return array<string, mixed>
     */
    /**
     * The "Mails" card: only for projects that hold mail.
     *
     * @return array<int, array<string, mixed>>
     */
    private function mailSection(Project $project): array
    {
        $counts = Mail::query()->inProject($project)->selectRaw('count(*) as total, sum(case when is_read then 0 else 1 end) as unread')->first();
        if ((int) $counts->total === 0) {
            return [];
        }

        return [[
            'type' => 'mail',
            'label' => 'Mails',
            'total' => (int) $counts->total,
            'unread' => (int) $counts->unread,
            'items' => MailListPage::threads($project->user, ['project' => $project], 'inbox', 5)['data'],
        ]];
    }

    private function overview(Project $project): array
    {
        $tasks = Task::query()->inProject($project);
        $today = Carbon::today();

        $counts = (clone $tasks)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $open = collect(TaskStatus::openValues())->sum(fn (string $status) => (int) ($counts[$status] ?? 0));
        $done = (int) ($counts[TaskStatus::Done->value] ?? 0);

        $dueSoon = TaskFilters::withListData((clone $tasks)->open()->whereNotNull('due_date')->whereDate('due_date', '<=', $today->copy()->addDays(7)))
            ->orderBy('due_date')->limit(8)->get();

        $subprojects = Project::query()->where('parent_id', $project->id)->orderBy('position')->get()
            ->map(function (Project $child) {
                $childTasks = Task::query()->inProject($child);

                return [
                    ...ProjectResource::make($child)->resolve(),
                    'open' => (clone $childTasks)->open()->count(),
                    'done' => (clone $childTasks)->where('status', TaskStatus::Done->value)->count(),
                ];
            });

        return [
            'sections' => [
                [
                    'type' => 'task',
                    'label' => 'Aufgaben',
                    'open' => $open,
                    'done' => $done,
                    'overdue' => (clone $tasks)->open()->whereDate('due_date', '<', $today)->count(),
                    'items' => TaskResource::collection($dueSoon)->resolve(),
                ],
                [
                    'type' => 'doc',
                    'label' => 'Docs',
                    'count' => Doc::query()->inProject($project)->count(),
                    'items' => Doc::query()->inProject($project)->with('tags:id')->latest('updated_at')->limit(6)->get()
                        ->map(fn (Doc $doc) => [...DocResource::make($doc)->resolve(), 'project_path' => ProjectPaths::path($project->user_id, $doc->project_id)])
                        ->all(),
                ],
                ...$this->mailSection($project),
            ],
            'subprojects' => $subprojects->all(),
        ];
    }
}
