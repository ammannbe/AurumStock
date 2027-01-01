<?php

namespace App\Auth;

/**
 * Where the buttons that start an OpenID Connect login lead. User panel: AUTH_OIDC_ENTRY_URL (e.g. the
 * AccountManager's /services/<key>/open, which grants access and syncs the groups first), otherwise the
 * app's own redirect. Admin panel: always the redirect with "?panel=admin", so the callback returns to
 * /admin (the entry URL would come back as a plain login of the user panel). Linking and confirming in
 * the profile always use the redirect, they need the intent in this app's session.
 */
class OidcEntry
{
    public static function url(string $panel = 'user'): string
    {
        if ($panel === 'admin') {
            return route('oidc.redirect', ['panel' => 'admin']);
        }

        $url = config('login.oidc.entry_url');

        return is_string($url) && trim($url) !== '' ? trim($url) : route('oidc.redirect');
    }
}
