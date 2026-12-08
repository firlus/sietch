<?php

namespace App\Http\Controllers;

use App\Actions\Tags\CreateTag;
use App\Actions\Tags\DeleteTag;
use App\Actions\Tags\UpdateTag;
use App\Models\Tag;
use App\Support\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TagController extends Controller
{
    public function index(Request $request): Response
    {
        $usage = Tag::query()->ownedBy($request->user())->withCount('tasks')->pluck('tasks_count', 'id');

        return Inertia::render('tags/index', ['usage' => $usage]);
    }

    public function store(Request $request, CreateTag $createTag): RedirectResponse
    {
        $createTag->handle(Actor::user($request->user()), $request->only('name', 'color', 'project_id'));

        return back();
    }

    public function update(Request $request, Tag $tag, UpdateTag $updateTag): RedirectResponse
    {
        $updateTag->handle(Actor::user($request->user()), $tag, $request->only('name', 'color'));

        return back();
    }

    public function destroy(Request $request, Tag $tag, DeleteTag $deleteTag): RedirectResponse
    {
        $deleteTag->handle(Actor::user($request->user()), $tag);

        return back();
    }
}
