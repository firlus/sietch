<?php

namespace App\Http\Controllers;

use App\Actions\Tasks\CreateTask;
use App\Actions\Tasks\DeleteTask;
use App\Actions\Tasks\RestoreTask;
use App\Actions\Tasks\UpdateTask;
use App\Models\Task;
use App\Support\Actor;
use App\Support\TaskListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    /**
     * Fixed filters of the global task views.
     *
     * @var array<string, array<string, mixed>>
     */
    private const VIEWS = [
        'inbox' => ['inbox' => true],
        'today' => ['due' => 'today', 'sort' => 'due'],
        'upcoming' => ['due' => 'upcoming', 'sort' => 'due'],
        'all' => [],
    ];

    public function index(Request $request, string $view = 'today'): Response
    {
        abort_unless(array_key_exists($view, self::VIEWS), 404);

        return Inertia::render('tasks/index', TaskListPage::props($request, $view, self::VIEWS[$view]));
    }

    public function store(Request $request, CreateTask $createTask): RedirectResponse
    {
        $task = $createTask->handle(Actor::user($request->user()), $request->all());

        Inertia::flash('created', $task->key);

        return back();
    }

    public function update(Request $request, Task $task, UpdateTask $updateTask): RedirectResponse
    {
        $result = $updateTask->handle(Actor::user($request->user()), $task, $request->all());

        if ($result['next_due_date']) {
            Inertia::flash('toast', [
                'title' => 'Wiederholung erledigt',
                'description' => 'Nächste Fälligkeit: '.Carbon::parse($result['next_due_date'])->locale('de')->isoFormat('dd, D. MMM'),
                'tone' => 'success',
            ]);
        }

        return back();
    }

    /**
     * Apply the same changes to several tasks (multi-select).
     */
    public function bulkUpdate(Request $request, UpdateTask $updateTask): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['string'],
            'changes' => ['required', 'array'],
        ]);

        $actor = Actor::user($request->user());
        DB::transaction(function () use ($data, $actor, $updateTask, $request) {
            Task::query()->ownedBy($request->user())->whereIn('id', $data['ids'])->get()
                ->each(fn (Task $task) => $updateTask->handle($actor, $task, $data['changes']));
        });

        return back();
    }

    public function destroy(Request $request, Task $task, DeleteTask $deleteTask): RedirectResponse
    {
        $deleteTask->handle(Actor::user($request->user()), $task);

        return back();
    }

    public function bulkDestroy(Request $request, DeleteTask $deleteTask): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['string']]);
        $actor = Actor::user($request->user());

        Task::query()->ownedBy($request->user())->whereIn('id', $data['ids'])->get()
            ->each(fn (Task $task) => $deleteTask->handle($actor, $task));

        return back();
    }

    public function restore(Request $request, Task $trashedTask, RestoreTask $restoreTask): RedirectResponse
    {
        $restoreTask->handle(Actor::user($request->user()), $trashedTask);

        return back();
    }
}
