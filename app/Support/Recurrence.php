<?php

namespace App\Support;

use App\Enums\RecurrenceMode;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use RRule\RRule;
use Throwable;

/**
 * Recurrence rules for tasks (RFC 5545 RRULE without DTSTART; the anchor is
 * the due date or, for "after completion", the completion date).
 */
final class Recurrence
{
    /**
     * Preset keys offered in the UI and accepted by MCP tools.
     *
     * @var array<string, string>
     */
    public const PRESETS = [
        'daily' => 'FREQ=DAILY',
        'weekdays' => 'FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR',
        'weekly' => 'FREQ=WEEKLY',
        'biweekly' => 'FREQ=WEEKLY;INTERVAL=2',
        'monthly' => 'FREQ=MONTHLY',
        'quarterly' => 'FREQ=MONTHLY;INTERVAL=3',
        'yearly' => 'FREQ=YEARLY',
    ];

    /**
     * Turn a preset key, "RRULE:…" or "FREQ=…" into a validated rule string.
     *
     * @throws InvalidArgumentException when the rule cannot be parsed or never repeats
     */
    public static function normalize(string $input): string
    {
        $input = trim($input);
        $rule = self::PRESETS[strtolower($input)] ?? preg_replace('/^RRULE:/i', '', $input);
        $rule = strtoupper((string) $rule);

        try {
            $parsed = new RRule($rule, '2026-01-01');
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('Ungültige Wiederholungsregel: '.$exception->getMessage(), previous: $exception);
        }

        if ($parsed->getOccurrencesAfter('2026-01-01', false, 1) === []) {
            throw new InvalidArgumentException('Die Wiederholungsregel erzeugt keinen weiteren Termin.');
        }

        return $rule;
    }

    public static function isValid(string $input): bool
    {
        try {
            self::normalize($input);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * The date of the next occurrence.
     *
     * Fixed: the first occurrence after the previous due date; if that lies in
     * the past, the first occurrence from today on. After completion: the first
     * occurrence after the completion date.
     */
    public static function nextDate(string $rule, RecurrenceMode $mode, ?DateTimeInterface $dueDate, DateTimeInterface $completedAt, ?DateTimeInterface $today = null): ?CarbonImmutable
    {
        $today = CarbonImmutable::instance($today ?? now())->startOfDay();
        $anchor = $mode === RecurrenceMode::Fixed && $dueDate !== null
            ? CarbonImmutable::instance($dueDate)->startOfDay()
            : CarbonImmutable::instance($completedAt)->startOfDay();

        $rrule = new RRule($rule, $anchor->format('Y-m-d'));
        $next = $rrule->getOccurrencesAfter($anchor->format('Y-m-d'), false, 1)[0] ?? null;

        if ($next !== null && $mode === RecurrenceMode::Fixed && CarbonImmutable::instance($next)->lt($today)) {
            $next = $rrule->getOccurrencesAfter($today->format('Y-m-d'), true, 1)[0] ?? null;
        }

        return $next ? CarbonImmutable::instance($next)->startOfDay() : null;
    }

    /**
     * German description, e.g. "wöchentlich am Montag".
     */
    public static function describe(?string $rule): ?string
    {
        if ($rule === null || $rule === '') {
            return null;
        }

        $preset = array_search($rule, self::PRESETS, true);
        $labels = [
            'daily' => 'Täglich',
            'weekdays' => 'An Werktagen',
            'weekly' => 'Wöchentlich',
            'biweekly' => 'Alle 2 Wochen',
            'monthly' => 'Monatlich',
            'quarterly' => 'Vierteljährlich',
            'yearly' => 'Jährlich',
        ];
        if ($preset !== false) {
            return $labels[$preset];
        }

        try {
            $text = (new RRule($rule, '2026-01-01'))->humanReadable(['locale' => 'de', 'include_start' => false, 'explicit_infinite' => false]);

            return ucfirst($text);
        } catch (Throwable) {
            return $rule;
        }
    }
}
