<?php

namespace App\Http\Controllers;

use App\Actions\Comments\AddComment;
use App\Actions\Comments\DeleteComment;
use App\Models\Comment;
use App\Models\Task;
use App\Support\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function store(Request $request, Task $task, AddComment $addComment): RedirectResponse
    {
        $addComment->handle(Actor::user($request->user()), $task, $request->only('body'));

        return back();
    }

    public function destroy(Request $request, Comment $comment, DeleteComment $deleteComment): RedirectResponse
    {
        $deleteComment->handle(Actor::user($request->user()), $comment);

        return back();
    }
}
