<?php

namespace App\Http\Middleware;

use App\Enums\TaskStatus;
use App\Events\EntityChanged;
use App\Http\Resources\ProjectResource;
use App\Http\Resources\TagResource;
use App\Models\InstanceSetting;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\Tag;
use App\Support\InboxSections;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\LiveProp;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'auth' => [
                'user' => fn () => $request->user()?->only('id', 'name', 'email', 'is_super_admin', 'task_layout'),
            ],
            'projects' => $request->user() ? $this->projects($request) : [],
            'tags' => $request->user() ? $this->tags($request) : [],
            'mailboxes' => $request->user() ? $this->mailboxes($request) : [],
            'inboxCount' => $request->user() ? $this->inboxCount($request) : 0,
            'instance' => fn () => [
                'registrationOpen' => ! InstanceSetting::needsSetup() && InstanceSetting::current()->registration_open,
            ],
        ];
    }

    /**
     * The sidebar project tree, live-updated through the user channel.
     */
    private function projects(Request $request): LiveProp
    {
        $user = $request->user();

        return Inertia::live(fn () => ProjectResource::collection(
            Project::query()->ownedBy($user)->orderBy('position')
                ->withCount(['tasks as open_task_count' => fn ($query) => $query->whereIn('status', TaskStatus::openValues())])
                ->get()
        )->resolve(), on: EntityChanged::NAME, channel: new PrivateChannel('users.'.$user->id), throttle: 500);
    }

    /**
     * Entries without a project across all entity types, for the sidebar's "Eingang".
     */
    private function inboxCount(Request $request): LiveProp
    {
        $user = $request->user();

        return Inertia::live(fn () => array_sum(InboxSections::counts($user)), on: EntityChanged::NAME, channel: new PrivateChannel('users.'.$user->id), throttle: 500);
    }

    /**
     * The user's mailboxes for the sidebar and pickers (never with passwords).
     */
    private function mailboxes(Request $request): LiveProp
    {
        $user = $request->user();

        return Inertia::live(
            fn () => Mailbox::query()->ownedBy($user)->orderBy('position')
                ->withCount(['mails as unread_count' => fn ($query) => $query->inInbox()->where('is_read', false)])
                ->get()
                ->map(fn (Mailbox $mailbox) => ['id' => $mailbox->id, 'name' => $mailbox->name, 'email' => $mailbox->email, 'project_id' => $mailbox->project_id, 'position' => $mailbox->position, 'unread_count' => (int) $mailbox->unread_count])
                ->all(),
            on: EntityChanged::NAME,
            channel: new PrivateChannel('users.'.$user->id),
            throttle: 500,
        );
    }

    private function tags(Request $request): LiveProp
    {
        $user = $request->user();

        return Inertia::live(
            fn () => TagResource::collection(Tag::query()->ownedBy($user)->orderBy('name')->get())->resolve(),
            on: EntityChanged::NAME,
            channel: new PrivateChannel('users.'.$user->id),
            throttle: 500,
        );
    }
}
