<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Mail\ApplyMailboxRules;
use App\Actions\Mail\CreateMailboxRule;
use App\Actions\Mail\DeleteMailboxRule;
use App\Actions\Mail\MoveMailboxRule;
use App\Actions\Mail\UpdateMailboxRule;
use App\Http\Controllers\Controller;
use App\Models\Mailbox;
use App\Models\MailboxRule;
use App\Support\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MailboxRuleController extends Controller
{
    public function index(Mailbox $mailbox): Response
    {
        return Inertia::render('settings/mailbox-rules', [
            'mailbox' => ['id' => $mailbox->id, 'name' => $mailbox->name, 'email' => $mailbox->email, 'project_id' => $mailbox->project_id],
            'rules' => $mailbox->rules()->get(['id', 'field', 'pattern', 'project_id', 'position']),
        ]);
    }

    public function store(Request $request, Mailbox $mailbox, CreateMailboxRule $createRule): RedirectResponse
    {
        $createRule->handle(Actor::user($request->user()), $mailbox, $request->only('field', 'pattern', 'project_id', 'before', 'after'));

        return back();
    }

    public function update(Request $request, Mailbox $mailbox, MailboxRule $rule, UpdateMailboxRule $updateRule): RedirectResponse
    {
        $updateRule->handle(Actor::user($request->user()), $rule, $request->only('field', 'pattern', 'project_id'));

        return back();
    }

    public function destroy(Request $request, Mailbox $mailbox, MailboxRule $rule, DeleteMailboxRule $deleteRule): RedirectResponse
    {
        $deleteRule->handle(Actor::user($request->user()), $rule);

        return back();
    }

    public function move(Request $request, Mailbox $mailbox, MailboxRule $rule, MoveMailboxRule $moveRule): RedirectResponse
    {
        $moveRule->handle(Actor::user($request->user()), $rule, $request->input('before'), $request->input('after'));

        return back();
    }

    public function apply(Request $request, Mailbox $mailbox, ApplyMailboxRules $applyRules): RedirectResponse
    {
        $changed = $applyRules->handle(Actor::user($request->user()), $mailbox);
        Inertia::flash('toast', ['title' => $changed === 1 ? '1 Mail neu zugeordnet' : "{$changed} Mails neu zugeordnet", 'tone' => 'success']);

        return back();
    }
}
