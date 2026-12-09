<?php

namespace App\Http\Controllers;

use App\Support\Entities;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Search across all linkable entity types (mention picker, link mode).
 */
class EntitySearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('q', ''));
        $types = array_values(array_filter(explode(',', (string) $request->query('types', ''))));

        $results = Entities::searchPresented($request->user(), $query, $types);

        return response()->json(['results' => $results]);
    }
}
