<?php

namespace App\Http\Resources;

use App\Models\DocFolder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DocFolder
 */
class DocFolderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'project_id' => $this->project_id,
            'parent_id' => $this->parent_id,
            'position' => $this->position,
        ];
    }
}
