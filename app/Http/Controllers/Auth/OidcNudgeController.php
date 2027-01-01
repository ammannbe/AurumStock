<?php

namespace App\Http\Controllers\Auth;

use App\Auth\OidcNudge;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OidcNudgeController
{
    /**
     * "Later" on the link banner.
     */
    public function dismiss(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user instanceof User) {
            OidcNudge::dismiss($user);
        }

        return redirect()->back(fallback: Filament::getPanel('user')->getUrl());
    }
}
