<?php

namespace Tests\Feature\Mail;

use App\Mail\Client\ImapEngineClient;
use App\Mail\Client\MailServerSettings;
use App\Mail\Client\SmtpSender;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Mime\Email;
use Tests\Fakes\FakeMailClient;
use Tests\TestCase;

/**
 * Runs against GreenMail from Sail when GREENMAIL_HOST is set (skipped in CI).
 */
#[Group('integration')]
class ImapEngineClientTest extends TestCase
{
    public function test_append_fetch_flags_and_move_against_greenmail(): void
    {
        $host = getenv('GREENMAIL_HOST');
        if (! $host) {
            $this->markTestSkipped('GREENMAIL_HOST is not set.');
        }

        $user = 'it'.bin2hex(random_bytes(4)).'@sietch.test';
        $client = new ImapEngineClient(new MailServerSettings($host, 3143, 'none', $user, $user));
        $client->testConnection();

        $client->append('INBOX', FakeMailClient::message('anna@example.test', $user, 'Integration', messageId: 'it@example.test'));
        $status = $client->status('INBOX');
        $this->assertGreaterThan(0, $status->uidValidity);

        $messages = iterator_to_array($client->fetchSince('INBOX', 0, 10), false);
        $this->assertCount(1, $messages);
        $this->assertSame('it@example.test', $messages[0]->messageId);
        $this->assertSame('Integration', $messages[0]->subject);

        $client->setSeen('INBOX', [$messages[0]->uid], true);
        $this->assertContains('\\Seen', $client->fetchFlags('INBOX', [$messages[0]->uid])[$messages[0]->uid]);

        $folders = collect($client->folders())->pluck('path');
        $this->assertContains('INBOX', $folders);

        $client->disconnect();
    }

    public function test_smtp_delivers_a_threaded_reply_to_greenmail(): void
    {
        $host = getenv('GREENMAIL_HOST');
        if (! $host) {
            $this->markTestSkipped('GREENMAIL_HOST is not set.');
        }

        $recipient = 'it'.bin2hex(random_bytes(4)).'@sietch.test';
        $email = (new Email)->from('me@sietch.test')->to($recipient)->subject('Re: Integration')->text('Antwort');
        $email->getHeaders()->addIdHeader('Message-ID', 'reply-it@sietch.test');
        $email->getHeaders()->addIdHeader('In-Reply-To', 'origin@sietch.test');
        (new SmtpSender)->send(new MailServerSettings($host, 3025, 'none', '', ''), $email);

        $client = new ImapEngineClient(new MailServerSettings($host, 3143, 'none', $recipient, $recipient));
        $messages = iterator_to_array($client->fetchSince('INBOX', 0, 10), false);
        $this->assertCount(1, $messages);
        $this->assertSame('reply-it@sietch.test', $messages[0]->messageId);
        $this->assertSame('origin@sietch.test', $messages[0]->inReplyTo);
        $client->disconnect();
    }
}
