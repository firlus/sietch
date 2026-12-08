<?php

namespace App\Http\Controllers;

use App\Http\Resources\TaskResource;
use App\Support\TaskFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Server-side task search for the command palette ("Weitere Treffer").
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));

        if ($query === '') {
            return response()->json(['tasks' => []]);
        }

        $tasks = TaskFilters::query($request->user(), ['search' => $query, 'status' => 'all'])
            ->reorder()
            ->orderByRaw("case when status in ('done', 'canceled') then 1 else 0 end")
            ->latest('updated_at')
            ->limit(20)
            ->get();

        return response()->json(['tasks' => TaskResource::collection($tasks)->resolve()]);
    }
}
