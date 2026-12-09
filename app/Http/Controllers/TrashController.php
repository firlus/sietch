<?php

namespace App\Http\Controllers;

use App\Actions\Trash\PurgeEntity;
use App\Support\Trash;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TrashController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('trash/index', ['items' => Trash::items($request->user())]);
    }

    public function destroy(Request $request, string $type, string $id, PurgeEntity $purgeEntity): RedirectResponse
    {
        $entity = Trash::find($request->user(), $type, $id);
        abort_if($entity === null, 404);

        $purgeEntity->handle($entity);
        Inertia::flash('toast', ['title' => 'Endgültig gelöscht']);

        return back();
    }

    public function empty(Request $request, PurgeEntity $purgeEntity): RedirectResponse
    {
        foreach (Trash::items($request->user()) as $item) {
            $entity = Trash::find($request->user(), $item['type'], $item['id']);
            if ($entity !== null) {
                $purgeEntity->handle($entity);
            }
        }
        Inertia::flash('toast', ['title' => 'Papierkorb geleert']);

        return back();
    }
}
