<?php

namespace App\Enums;

enum LinkKind: string
{
    /** Created from a [[type:id]] token in free text; disappears with the token. */
    case Mention = 'mention';

    /** Created by hand ("Verknüpfen mit …"); removed by hand. */
    case Related = 'related';

    /** A task created from a mail (source = task, target = mail); removed by hand like related. */
    case CreatedFrom = 'created_from';
}
