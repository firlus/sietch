<?php

namespace Tests\Unit\Mail;

use App\Mail\Client\MailFolderInfo;
use PHPUnit\Framework\TestCase;
use Tests\Fakes\FakeMailClient;

class FakeMailClientTest extends TestCase
{
    public function test_messages_get_increasing_uids_and_parse_into_fetched_messages(): void
    {
        $client = new FakeMailClient;
        $first = $client->deliver('INBOX', FakeMailClient::message('Anna <anna@example.test>', 'dev@sietch.test', 'Hallo', messageId: 'one@example.test'));
        $second = $client->deliver('INBOX', FakeMailClient::message('bob@example.test', 'dev@sietch.test', 'Re: Hallo', headers: ['In-Reply-To' => '<one@example.test>', 'References' => '<one@example.test>']));

        $this->assertSame([1, 2], [$first, $second]);
        $messages = iterator_to_array($client->fetchSince('INBOX', 0, 10), false);
        $this->assertCount(2, $messages);
        $this->assertSame('one@example.test', $messages[0]->messageId);
        $this->assertSame('anna@example.test', $messages[0]->from?->email);
        $this->assertSame('Anna', $messages[0]->from?->name);
        $this->assertSame('one@example.test', $messages[1]->inReplyTo);
        $this->assertSame(['one@example.test'], $messages[1]->references);
        $this->assertCount(1, iterator_to_array($client->fetchSince('INBOX', 1, 10), false));
        $this->assertSame(2, iterator_to_array($client->fetchSince('INBOX', 0, 1), false)[0]->uid);
    }

    public function test_flags_move_and_append_change_the_server(): void
    {
        $client = new FakeMailClient;
        $uid = $client->deliver('INBOX', FakeMailClient::message('a@example.test', 'dev@sietch.test', 'Hallo'));

        $client->setSeen('INBOX', [$uid], true);
        $this->assertSame([$uid => ['\\Seen']], $client->fetchFlags('INBOX', [$uid]));

        $client->move('INBOX', [$uid], 'Archive');
        $this->assertSame([], $client->uidsIn('INBOX'));
        $this->assertSame([1], $client->uidsIn('Archive'));

        $client->append('Sent', FakeMailClient::message('dev@sietch.test', 'a@example.test', 'Antwort'), ['\\Seen']);
        $this->assertSame(2, $client->status('Sent')->uidNext);
    }

    public function test_folder_roles_come_from_special_use_flags_or_names(): void
    {
        $this->assertSame('sent', MailFolderInfo::roleFor('Gesendet', []));
        $this->assertSame('archive', MailFolderInfo::roleFor('Whatever', ['\\Archive']));
        $this->assertSame('inbox', MailFolderInfo::roleFor('INBOX', []));
        $this->assertSame('trash', MailFolderInfo::roleFor('INBOX.Trash', []));
        $this->assertNull(MailFolderInfo::roleFor('Projekte', []));
    }
}
