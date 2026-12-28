<?php

namespace App\Modules\AuthAccess\Enums;

/** What happened with the email that should tell the client. */
enum NoticeResult
{
    case Sent;
    case Failed;
    case NotNeeded;
    case NoAccount;
}
