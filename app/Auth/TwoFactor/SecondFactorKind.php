<?php

declare(strict_types=1);

namespace App\Auth\TwoFactor;

enum SecondFactorKind
{
    case Authenticator;
    case RecoveryCode;
}
