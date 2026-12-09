<?php

namespace App\Http\Controllers;

use App\Actions\Comments\AddComment;
use App\Actions\Docs\CreateDoc;
use App\Actions\Docs\DuplicateDoc;
use App\Actions\Docs\RestoreDoc;
use App\Actions\Docs\TrashDoc;
use App\Actions\Docs\UpdateDoc;
use App\Models\Doc;
use App\Support\Actor;
use App\Support\DocPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DocController extends Controller
{
    /**
     * The tree of all projects, their folders and docs; `?doc=` opens a doc next to it.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('docs/index', DocPage::area($request->user(), 'all', $request->query('doc')));
    }

    /**
     * Docs › Eingang: docs and folders without a project.
     */
    public function inbox(Request $request): Response
    {
        return Inertia::render('docs/index', DocPage::area($request->user(), 'inbox', $request->query('doc')));
    }

    /**
     * The same docs area with this doc selected, so links and mentions work.
     */
    public function show(Request $request, Doc $doc): Response
    {
        return Inertia::render('docs/index', DocPage::area($request->user(), $doc->project_id ? 'all' : 'inbox', $doc->id));
    }

    public function store(Request $request, CreateDoc $createDoc): RedirectResponse
    {
        $doc = $createDoc->handle(Actor::user($request->user()), $request->except('open'));

        Inertia::flash('created', $doc->id);

        return $request->boolean('open') ? redirect()->route('docs.show', $doc) : back();
    }

    public function comment(Request $request, Doc $doc, AddComment $addComment): RedirectResponse
    {
        $addComment->handle(Actor::user($request->user()), $doc, $request->only('body'));

        return back();
    }

    public function update(Request $request, Doc $doc, UpdateDoc $updateDoc): RedirectResponse
    {
        $updateDoc->handle(Actor::user($request->user()), $doc, $request->all());

        return back();
    }

    public function destroy(Request $request, Doc $doc, TrashDoc $trashDoc): RedirectResponse
    {
        $trashDoc->handle(Actor::user($request->user()), $doc);

        return back();
    }

    public function restore(Request $request, Doc $trashedDoc, RestoreDoc $restoreDoc): RedirectResponse
    {
        $restoreDoc->handle(Actor::user($request->user()), $trashedDoc);

        return back();
    }

    public function duplicate(Request $request, Doc $doc, DuplicateDoc $duplicateDoc): RedirectResponse
    {
        $copy = $duplicateDoc->handle(Actor::user($request->user()), $doc);

        Inertia::flash('created', $copy->id);

        return back();
    }
}
