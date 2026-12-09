<?php

namespace App\Http\Controllers;

use App\Events\EntityChanged;
use App\Support\InboxSections;
use App\Support\MailListPage;
use App\Support\TaskListPage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InboxController extends Controller
{
    /**
     * Everything without a project, across entity types.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('inbox/index', [
            'sections' => Inertia::live(fn () => InboxSections::for($user), on: EntityChanged::NAME, channel: new PrivateChannel('users.'.$user->id), throttle: 250),
            'openTask' => TaskListPage::openTaskProp($request),
            'openThread' => MailListPage::openThreadProp($request),
        ]);
    }
}
