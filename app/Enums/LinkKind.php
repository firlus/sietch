<?php

namespace App\Enums;

enum LinkKind: string
{
    /** Created from a [[type:id]] token in free text; disappears with the token. */
    case Mention = 'mention';

    /** Created by hand ("Verknüpfen mit …"); removed by hand. */
    case Related = 'related';
}
