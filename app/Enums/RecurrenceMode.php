<?php

namespace App\Enums;

enum RecurrenceMode: string
{
    /** The next occurrence follows the rule from the previous due date. */
    case Fixed = 'fixed';

    /** The next occurrence is counted from the day the task was completed. */
    case AfterCompletion = 'after_completion';
}
