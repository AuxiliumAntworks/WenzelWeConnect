<?php
declare(strict_types=1);

namespace App\Tenancy;

/** Levels within one exact tenant/scope; no delete or administration rights. */
enum AccessLevel: int
{
    case None = 0;
    case Info = 1;
    case Read = 2;
    case Write = 3;
}
