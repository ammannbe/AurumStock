# AI Development Instructions

## Project

This is a Laravel precious metals inventory application.

The app manages:
- products
- depositories
- stock prices
- stock price history
- exchange rates
- exports

## Tech Stack

- Laravel v13
- DDEV
- MariaDB
- Filament v5
- Laravel Passport (OAuth for MCP clients)
- Laravel Socialite + `kovah/laravel-socialite-oidc` (optional SSO login)
- Laravel MCP
- Laravel Livewire v4
- Pest
- Laravel Pint
- Larastan

## Command Rules

Use DDEV commands only:

```bash
ddev artisan
ddev composer
ddev npm
ddev <custom command>
````

After code changes, run:

```bash
ddev composer test
ddev composer pint
ddev composer phpstan
```

If any command fails, repeat the process from the beginning.

## General Rules

* Use Laravel conventions unless explicitly told otherwise.
* Prefer simple code over abstraction.
* Do not introduce new packages without asking first.
* Do not edit vendor files.
* Use Form Requests for validation in custom controllers.
* Use Policies for authorization.
* Use Pest for tests.
* Use factories for test data.
* Use Filament for main CRUD interfaces.
* Only authenticated users can access the app; guests never see any data.
* Accounts are created by an admin or, with the optional SSO login, on the first sign-in of a provider user
  (only members of `AUTH_OIDC_REQUIRED_GROUP` if set). There is no self-registration form.

## MCP Rules

* MCP server `/mcp/aurum` (`routes/ai.php`, `app/Mcp`), OAuth via Laravel Passport (`auth:api`, scope `mcp:use`).
* Permissions per AI client live in `mcp_grants` (`App\Mcp\McpPermission`); every tool extends `AurumTool` and declares its permission, tools without permission are hidden and refused.
* Tools only create data, never update or delete existing records; all queries are scoped to the user.
* Tool output and validation messages are English (`AurumServer::runMethodHandle`).
* Tests: `mcpConnect($user, [...])` in `tests/Pest.php` acts as a connected client.

## Exchange Rules

* Exchanges are based on USD.
* Meaning: 1 USD = exchange.value in the target currency.
* Preferred currencies: USD, CHF, EUR.

## Authentication Rules

* Use Filament authentication. Both panels (user `/app`, admin `/admin`) use the `web` guard and the same login page
  `App\Filament\Auth\Login`; one sign-in covers both, `/admin` needs `users.is_admin`.
* The app has no self-registration and no password reset. Local accounts are created by an admin; the OIDC login can
  create member accounts (see Authentication (SSO)).
* Guests opening `/oauth/authorize` (AI clients, MCP) are sent to `/app/login` and come back through `url.intended`,
  also after an SSO login.
* `users.two_factor_enabled` / `users.passkey_enabled` are unused flags: there is no local second factor. Linked
  accounts get theirs from the provider (Pocket ID: passkeys).

## Authentication (SSO)

Optional OpenID Connect login (Pocket ID), ported from RecipeManager (same behaviour as Shoppinglist and Chorelist;
no households, entitlements or AccountManager reporting here).

* Config: `config/login.php` (`AUTH_LOCAL_ENABLED`, `AUTH_OIDC_*`) and `config/services.php` `oidc` (`AUTH_OIDC_ISSUER`,
  `AUTH_OIDC_CLIENT_ID`, `AUTH_OIDC_CLIENT_SECRET`). Off by default. `App\Auth\OidcProvider` also checks `iss`,
  `aud`/`azp` and `exp` of the ID token (`OidcClaims`). Redirect URI at the provider: `<APP_URL>/auth/oidc/callback`.
* Routes `/auth/oidc/redirect` and `/auth/oidc/callback` (`OidcController`, intents `login`, `link`, `confirm`; 404 while
  disabled). Matching in `App\Auth\OidcLogin`: by `users.oidc_sub`, otherwise by e-mail only if the provider marks it
  verified. Unknown users get an account with `AUTH_OIDC_REGISTRATION` (default true): name from the provider, no
  password, `is_admin=false`, currency/language from the column defaults. `AUTH_OIDC_REQUIRED_GROUP` checks the
  `groups` claim on every sign-in (also of linked users).
* Panels: the button (`filament/oidc-login-button.blade.php`, render hook `AUTH_LOGIN_FORM_BEFORE` in both panels)
  leads to `AUTH_OIDC_ENTRY_URL` (e.g. the AccountManager's `/services/<key>/open`) or `/auth/oidc/redirect` in the user
  panel, and always to `/auth/oidc/redirect?panel=admin` in the admin panel (back to `/admin`; non-admins land in
  `/app`). `url.intended` wins over the panel.
* Linked accounts are SSO-only (`OidcAccount`): linking removes the password, rotates the remember token, deletes
  reset tokens and the other sessions (database session driver). `UserObserver::saving` throws if a linked account
  would get a password; link/unlink only through `OidcAccount`. `User::getAuthPassword()` returns `''` for accounts
  without password (remember-me keeps working). The local login refuses linked accounts with "This account is connected
  to :provider" (`Login::throwFailureValidationException()`); "Change Password" is hidden for them.
* `AUTH_LOCAL_ENABLED=false` hides the password form (`/app/login?local=1` or `/admin/login?local=1` shows it) and
  allows password logins for admins only (emergency access). Emergency admins must stay unlinked.
* Profile (`App\Filament\Pages\User\Profile`): "Link :provider" (asks for the current password, then
  `/auth/oidc/redirect?link=1`), "Unlink from :provider" (needs an OIDC sign-in within 15 min, otherwise
  `?confirm=1` first; then a new password). Linked accounts show "Connected with …" and a read-only e-mail.
* Nudge banner (`AUTH_OIDC_NUDGE`, `AUTH_OIDC_NUDGE_DAYS`; `filament/oidc-nudge.blade.php`, user panel `CONTENT_START`):
  "Later" posts to `/auth/oidc/nudge/dismiss` and stores `users.oidc_nudge_dismissed_at`.
* Label (`App\Auth\OidcLabel`): `AUTH_OIDC_LABEL`, otherwise Pocket ID's application name from
  `<issuer>/api/application-configuration` (cached a day, a failure an hour), otherwise "SSO".
* Profile picture: `users.avatar_url` = the `picture` claim (`getRaw()`, the package maps no avatar), set by
  `OidcLogin::resolve()` on every sign-in/link, null when missing; `OidcAvatar::accept()` keeps only `https://` URLs
  on the host of `AUTH_OIDC_ISSUER`, max. 2048 chars; `OidcAccount::unlink()` clears it; not fillable, hidden.
  `User::avatarUrl()`/`getFilamentAvatarUrl()` (linked accounts only). Shown in the user menu of both panels and on
  the profile ("Profile picture", read-only, hint "AccountManager" without link: Aurum has no AccountManager URL)
  through the override `resources/views/vendor/filament-panels/components/avatar/user.blade.php` (no referrer, lazy,
  empty alt, `onerror` → initials). Never stored or fetched server-side; the panels send no CSP. Never for other
  people. Tests `OidcAvatarTest`.
* Way back: `ddev artisan users:unlink-oidc {emails*} {--all}` unlinks and asks for a new password per account
  (interactive only; the app has no "Forgot password").
* Local test: Pocket ID of the AccountManager DDEV project (see its `AGENTS.md`); set the `AUTH_OIDC_*` values in
  `.ddev/config.local.yaml` (`web_environment`, git-ignored), not in git. Tests never call a provider: Socialite mock
  helpers `oidcEnable()`, `oidcReturns()`, `oidcCallback()` in `tests/Pest.php` (tests `Oidc*Test.php`).

## Testing Rules

Add or update Pest tests for every functional change.

Important test areas:

* authentication (including the SSO login: `tests/Feature/Oidc*Test.php`)
* policies
* filament pages
* filament resources
* profile update

## Before Finishing

Report:

* what changed
* tests result
* pint result
* phpstan result
* open follow-ups
