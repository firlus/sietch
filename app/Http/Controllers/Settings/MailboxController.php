<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Mail\CheckMailboxConnection;
use App\Actions\Mail\CreateMailbox;
use App\Actions\Mail\DeleteMailbox;
use App\Actions\Mail\MailboxRules;
use App\Actions\Mail\UpdateMailbox;
use App\Http\Controllers\Controller;
use App\Http\Resources\MailboxResource;
use App\Models\Mailbox;
use App\Support\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MailboxController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('settings/mailboxes', [
            'mailboxSettings' => MailboxResource::collection(Mailbox::query()->ownedBy($request->user())->orderBy('position')->get())->resolve(),
        ]);
    }

    public function store(Request $request, CreateMailbox $createMailbox): RedirectResponse
    {
        $mailbox = $createMailbox->handle(Actor::user($request->user()), $request->all());
        Inertia::flash('toast', ['title' => "„{$mailbox->name}“ verbunden", 'tone' => 'success']);

        return back();
    }

    public function update(Request $request, Mailbox $mailbox, UpdateMailbox $updateMailbox): RedirectResponse
    {
        $updateMailbox->handle(Actor::user($request->user()), $mailbox, $request->all());

        return back();
    }

    public function destroy(Request $request, Mailbox $mailbox, DeleteMailbox $deleteMailbox): RedirectResponse
    {
        $deleteMailbox->handle(Actor::user($request->user()), $mailbox);

        return back();
    }

    /**
     * Test the connection with the form's values without saving. An existing mailbox's
     * stored passwords are used when the form leaves them empty.
     */
    public function test(Request $request, CheckMailboxConnection $checkConnection): RedirectResponse
    {
        $existing = $request->filled('id') ? Mailbox::query()->ownedBy($request->user())->whereKey($request->input('id'))->firstOrFail() : null;
        $input = array_filter($request->except('id'), fn ($value) => $value !== null && $value !== '');
        $rules = $existing ? MailboxRules::update($request->user()) : MailboxRules::create($request->user());
        $data = validator($input, $rules)->validate();

        $mailbox = $existing ? $existing->replicate()->fill($data) : new Mailbox($data);
        $checkConnection->handle($mailbox);

        Inertia::flash('toast', ['title' => 'Verbindung funktioniert', 'tone' => 'success']);

        return back();
    }
}
