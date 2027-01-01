<?php

namespace App\Observers;

use App\Models\User;
use LogicException;

class UserObserver
{
    /**
     * A linked account signs in through the OIDC provider only; link and unlink through App\Auth\OidcAccount.
     */
    public function saving(User $user): void
    {
        if ($user->isLinkedToOidc() && $user->password !== null && $user->isDirty(['password', 'oidc_sub'])) {
            throw new LogicException('An account linked to the OIDC sign-in cannot have a password.');
        }
    }
}
