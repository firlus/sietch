<?php

use App\Models\Project;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('users.{id}', fn (User $user, int $id) => $user->id === $id);

Broadcast::channel('projects.{projectId}', fn (User $user, string $projectId) => Project::query()->ownedBy($user)->whereKey($projectId)->exists());

Broadcast::channel('tags.{tagId}', fn (User $user, string $tagId) => Tag::query()->ownedBy($user)->whereKey($tagId)->exists());
