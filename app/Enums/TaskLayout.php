<?php

namespace App\Enums;

/**
 * How task views open by default: as a list or as a status board.
 */
enum TaskLayout: string
{
    case List = 'list';
    case Board = 'board';
}
