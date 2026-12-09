<?php

namespace Tests\Unit;

use App\Support\Mentions;
use PHPUnit\Framework\TestCase;

class MentionsTest extends TestCase
{
    private const TASK = '01kbtd0f7z0a5m2q3r4s5t6v7w';

    private const DOC = '01kbtd0f7z0a5m2q3r4s5t6v7x';

    public function test_it_parses_tokens_with_and_without_alias(): void
    {
        $refs = Mentions::parse('Siehe [[task:'.self::TASK.']] und [[doc:'.self::DOC.'|Belege 2026]].');

        $this->assertSame([
            ['type' => 'task', 'id' => self::TASK, 'alias' => null],
            ['type' => 'doc', 'id' => self::DOC, 'alias' => 'Belege 2026'],
        ], $refs);
    }

    public function test_it_ignores_code_duplicates_and_broken_tokens(): void
    {
        $text = '`[[task:'.self::TASK."]]`\n```\n[[doc:".self::DOC."]]\n```\n[[task:kein-ulid]] [[task:".self::TASK.']] [[task:'.self::TASK.']] [[doc:'.self::DOC;

        $this->assertSame([['type' => 'task', 'id' => self::TASK, 'alias' => null]], Mentions::parse($text));
    }
}
