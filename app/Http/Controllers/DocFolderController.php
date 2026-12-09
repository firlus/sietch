<?php

namespace App\Http\Controllers;

use App\Actions\Docs\CreateFolder;
use App\Actions\Docs\RestoreFolder;
use App\Actions\Docs\TrashFolder;
use App\Actions\Docs\UpdateFolder;
use App\Models\DocFolder;
use App\Support\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DocFolderController extends Controller
{
    public function store(Request $request, CreateFolder $createFolder): RedirectResponse
    {
        $folder = $createFolder->handle(Actor::user($request->user()), $request->all());

        Inertia::flash('created', $folder->id);

        return back();
    }

    public function update(Request $request, DocFolder $folder, UpdateFolder $updateFolder): RedirectResponse
    {
        $updateFolder->handle(Actor::user($request->user()), $folder, $request->all());

        return back();
    }

    public function destroy(Request $request, DocFolder $folder, TrashFolder $trashFolder): RedirectResponse
    {
        $trashFolder->handle(Actor::user($request->user()), $folder);

        return back();
    }

    public function restore(Request $request, DocFolder $trashedFolder, RestoreFolder $restoreFolder): RedirectResponse
    {
        $restoreFolder->handle(Actor::user($request->user()), $trashedFolder);

        return back();
    }
}
