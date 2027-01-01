<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Local login
    |--------------------------------------------------------------------------
    |
    | E-mail and password login of the app itself (both panels). When disabled,
    | only admins may still sign in with a password (emergency access, e.g.
    | while the OpenID Connect provider is down). Accounts linked to the OpenID
    | Connect login never sign in with a password (App\Auth\OidcAccount), so
    | emergency admins stay unlinked.
    |
    */

    'local' => [
        'enabled' => (bool) env('AUTH_LOCAL_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | OpenID Connect login
    |--------------------------------------------------------------------------
    |
    | Optional "Sign in with …" through any OpenID Connect provider (e.g.
    | Pocket ID). The provider connection itself is configured in
    | config/services.php ("oidc").
    |
    */

    'oidc' => [
        'enabled' => (bool) env('AUTH_OIDC_ENABLED', false),
        // Name on the buttons; empty: the APP_NAME of a Pocket ID provider, otherwise "SSO" (App\Auth\OidcLabel).
        'label' => env('AUTH_OIDC_LABEL') ?: null,

        // Optional: where the "Sign in with …" button of the user panel leads instead of the app's own
        // redirect, e.g. the AccountManager's /services/<key>/open (grants access, then starts the login
        // here). Linking in the profile and the admin panel always use the redirect (App\Auth\OidcEntry).
        'entry_url' => env('AUTH_OIDC_ENTRY_URL') ?: null,

        // Optional: where users create an account at the provider (e.g. the AccountManager's /register).
        'signup_url' => env('AUTH_OIDC_SIGNUP_URL') ?: null,

        // Create a new account on the first OIDC login of an unknown user.
        'registration' => (bool) env('AUTH_OIDC_REGISTRATION', true),

        // Banner in the user panel offering unlinked users to link the sign-in (App\Auth\OidcNudge). nudge_days:
        // show it again this many days after "Later"; empty or 0: never again.
        'nudge' => (bool) env('AUTH_OIDC_NUDGE', false),
        'nudge_days' => (int) env('AUTH_OIDC_NUDGE_DAYS', 0),

        // Only users with this value in the "groups" claim may sign in.
        'required_group' => env('AUTH_OIDC_REQUIRED_GROUP') ?: null,
    ],

];
