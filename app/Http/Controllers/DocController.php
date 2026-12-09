<?php

namespace App\Http\Controllers;

use App\Actions\Docs\CreateDoc;
use App\Actions\Docs\DuplicateDoc;
use App\Actions\Docs\RestoreDoc;
use App\Actions\Docs\TrashDoc;
use App\Actions\Docs\UpdateDoc;
use App\Models\Doc;
use App\Support\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DocController extends Controller
{
    public function store(Request $request, CreateDoc $createDoc): RedirectResponse
    {
        $doc = $createDoc->handle(Actor::user($request->user()), $request->all());

        Inertia::flash('created', $doc->id);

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
