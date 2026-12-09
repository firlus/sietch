<?php

namespace App\Http\Controllers;

use App\Actions\Links\LinkEntities;
use App\Actions\Links\UnlinkEntities;
use App\Models\Link;
use App\Support\Actor;
use App\Support\Entities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class LinkController extends Controller
{
    public function store(Request $request, LinkEntities $linkEntities): RedirectResponse
    {
        $types = array_keys(Entities::TYPES);
        $data = $request->validate([
            'source_type' => ['required', Rule::in($types)],
            'source_id' => ['required', 'string'],
            'target_type' => ['required', Rule::in($types)],
            'target_id' => ['required', 'string'],
        ]);

        $linkEntities->handle(Actor::user($request->user()), $data['source_type'], $data['source_id'], $data['target_type'], $data['target_id']);

        Inertia::flash('toast', ['title' => 'Verknüpft', 'tone' => 'success']);

        return back();
    }

    public function destroy(Request $request, Link $link, UnlinkEntities $unlinkEntities): RedirectResponse
    {
        $unlinkEntities->handle(Actor::user($request->user()), $link);

        return back();
    }
}
