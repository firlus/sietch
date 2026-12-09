<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Events\EntityChanged;
use App\Http\Resources\TaskResource;
use App\Models\Mail;
use App\Models\Project;
use App\Models\Task;
use App\Support\InboxSections;
use App\Support\MailListPage;
use App\Support\TaskFilters;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The overview ("Übersicht"), Sietch's start page: what is due today, and how projects stand.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $channel = new PrivateChannel('users.'.$user->id);

        return Inertia::render('home', [
            'dashboard' => Inertia::live(function () use ($user) {
                $today = Carbon::today();
                $due = TaskFilters::withListData(TaskFilters::query($user, ['due' => 'today', 'sort' => 'due']))->limit(12)->get();
                $upcoming = TaskFilters::withListData(TaskFilters::query($user, ['due_after' => $today->copy()->addDay()->toDateString(), 'due_before' => $today->copy()->addDays(7)->toDateString(), 'sort' => 'due']))->limit(8)->get();

                $projects = Project::query()->ownedBy($user)->whereNull('parent_id')->whereNull('archived_at')->orderBy('position')->limit(8)->get()
                    ->map(function (Project $project) {
                        $counts = Task::query()->inProject($project)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
                        $open = collect(TaskStatus::openValues())->sum(fn (string $status) => (int) ($counts[$status] ?? 0));

                        return [
                            'id' => $project->id,
                            'name' => $project->name,
                            'emoji' => $project->emoji,
                            'color' => $project->color,
                            'open' => $open,
                            'done' => (int) ($counts[TaskStatus::Done->value] ?? 0),
                        ];
                    });

                return [
                    'due' => TaskResource::collection($due)->resolve(),
                    'overdueCount' => Task::query()->ownedBy($user)->open()->whereDate('due_date', '<', $today)->count(),
                    'dueTodayCount' => Task::query()->ownedBy($user)->open()->whereDate('due_date', $today)->count(),
                    'inbox' => InboxSections::counts($user),
                    'upcoming' => TaskResource::collection($upcoming)->resolve(),
                    'projects' => $projects->all(),
                    'unreadMails' => $user->mailboxes()->exists() ? MailListPage::threads($user, ['unread' => true], 'inbox', 8)['data'] : null,
                    'unreadMailCount' => Mail::query()->ownedBy($user)->inInbox()->where('is_read', false)->distinct()->count('thread_key'),
                ];
            }, on: EntityChanged::NAME, channel: $channel, throttle: 500),
        ]);
    }
}
