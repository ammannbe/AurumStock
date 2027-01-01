<?php

namespace App\Filament\Pages\User;

use App\Auth\OidcAccount;
use App\Auth\OidcLabel;
use App\Enums\Currency;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Profile: name, e-mail, preferences. Accounts linked to the OIDC sign-in (users.oidc_sub) show "Connected
 * with …", their e-mail is read-only (it comes from the provider) and they can only unlink together with a
 * new password, after a recent OIDC sign-in. Unlinked accounts can link the sign-in after confirming their
 * password (App\Auth\OidcAccount).
 */
class Profile extends Page implements HasForms
{
    use InteractsWithForms;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-user';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = null;

    protected static \UnitEnum|string|null $navigationGroup = null;

    protected static ?string $slug = 'profile';

    protected string $view = 'filament.pages.user.profile';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Profile');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Account');
    }

    public function mount(): void
    {
        /** @var User $user */
        $user = Auth::user();

        $preferredCurrency = $user->getAttribute('preferred_currency');

        if ($preferredCurrency instanceof Currency) {
            $preferredCurrency = $preferredCurrency->value;
        }

        if (! is_string($preferredCurrency) || $preferredCurrency === '') {
            $preferredCurrency = Currency::USD->value;
        }

        $preferredLocale = $user->preferredLocale();

        $this->getSchema('form')?->fill([
            'name' => $user->name,
            'email' => $user->email,
            'notes' => $user->notes,
            'preferred_currency' => $preferredCurrency,
            'preferred_locale' => $preferredLocale,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $linked = $this->profileUser()->isLinkedToOidc();

        return $schema
            ->components([
                // The provider's picture (App\Auth\OidcAvatar), read-only: it is changed in the AccountManager.
                View::make('filament.profile-avatar')
                    ->viewData(['user' => $this->profileUser()])
                    ->visible($linked),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->required()
                    ->email()
                    ->maxLength(255)
                    ->rules([
                        Rule::unique(User::class, 'email')->ignore(Auth::id()),
                    ])
                    // A linked account's address belongs to its provider account.
                    ->disabled($linked)
                    ->dehydrated(! $linked)
                    ->belowContent($linked ? __('To change it, unlink :provider first.', ['provider' => OidcLabel::get()]) : null),
                TextEntry::make('oidcSignIn')
                    ->label(__('Sign-in'))
                    ->state(fn (): string => __('Connected with :provider', ['provider' => OidcLabel::get()]))
                    ->icon('heroicon-o-link')
                    ->belowContent(__('Signing in with a password is turned off for this account.'))
                    ->visible($linked),
                Select::make('preferred_currency')
                    ->label(__('Preferred Currency'))
                    ->options(Currency::toArray())
                    ->searchable()
                    ->required(),
                Select::make('preferred_locale')
                    ->label(__('Language'))
                    ->options([
                        'en' => __('English'),
                        'de' => __('German'),
                        'de_CH' => __('German (Switzerland)'),
                    ])
                    ->required(),
                Textarea::make('notes')
                    ->rows(4)
                    ->maxLength(5000),
            ])
            ->statePath('data');
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->linkOidcAction(),
            $this->unlinkOidcAction(),
        ];
    }

    private function linkOidcAction(): Action
    {
        return Action::make('linkOidc')
            ->label(fn (): string => __('Link :provider', ['provider' => OidcLabel::get()]))
            ->icon('heroicon-o-link')
            ->color('gray')
            ->visible(fn (): bool => config('login.oidc.enabled') && ! $this->profileUser()->isLinkedToOidc())
            ->modalDescription(fn (): string => __('You then sign in with :provider only: your password is removed and your other devices are signed out.', ['provider' => OidcLabel::get()]))
            ->modalSubmitActionLabel(fn (): string => __('Continue with :provider', ['provider' => OidcLabel::get()]))
            // Linking removes the password, so a session alone (e.g. an unlocked device) is not enough.
            ->schema(fn (): array => $this->profileUser()->password === null ? [] : [
                TextInput::make('currentPassword')
                    ->label(__('Current Password'))
                    ->password()
                    ->revealable()
                    ->autocomplete('current-password')
                    ->currentPassword(guard: 'web')
                    ->required(),
            ])
            ->rateLimit(5)
            ->action(function (): void {
                app(OidcAccount::class)->rememberPasswordConfirmation();

                $this->redirect(route('oidc.redirect', ['link' => 1]));
            });
    }

    /**
     * Without a recent OIDC sign-in the action first sends the user to the provider
     * (OidcController "confirm"), which returns here with the action opened.
     */
    private function unlinkOidcAction(): Action
    {
        $confirmed = fn (): bool => app(OidcAccount::class)->hasRecentSignIn();

        return Action::make('unlinkOidc')
            ->label(fn (): string => __('Unlink from :provider', ['provider' => OidcLabel::get()]))
            ->icon('heroicon-o-link-slash')
            ->color('gray')
            // Without the OIDC login there is nothing to confirm with; users:unlink-oidc is the way back then.
            ->visible(fn (): bool => config('login.oidc.enabled') && $this->profileUser()->isLinkedToOidc())
            ->modalDescription(fn (): string => $confirmed()
                ? __('Choose a password. You then sign in with your e-mail address and this password instead of :provider.', ['provider' => OidcLabel::get()])
                : __('For your security, confirm with :provider first. You then choose a new password.', ['provider' => OidcLabel::get()]))
            ->modalSubmitActionLabel(fn (): string => $confirmed()
                ? __('Unlink')
                : __('Continue with :provider', ['provider' => OidcLabel::get()]))
            ->schema(fn (): array => ! $confirmed() ? [] : [
                TextInput::make('password')
                    ->label(__('New Password'))
                    ->password()
                    ->revealable()
                    ->required()
                    ->rule(Password::min(8))
                    ->autocomplete('new-password')
                    ->same('passwordConfirmation'),
                TextInput::make('passwordConfirmation')
                    ->label(__('Confirm New Password'))
                    ->password()
                    ->revealable()
                    ->required()
                    ->autocomplete('new-password')
                    ->dehydrated(false),
            ])
            ->action(function (array $data) use ($confirmed): void {
                if (! $confirmed() || ! is_string($data['password'] ?? null)) {
                    $this->redirect(route('oidc.redirect', ['confirm' => 1]));

                    return;
                }

                app(OidcAccount::class)->unlink($this->profileUser(), $data['password']);

                Notification::make()->success()->title(__('The sign-in is unlinked. You now sign in with your e-mail address and password.'))->send();

                $this->redirect(static::getUrl());
            });
    }

    private function profileUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    public function save(): void
    {
        /** @var User $user */
        $user = Auth::user();
        /** @var array{name: string, email?: string, preferred_currency: string, preferred_locale: string, notes: ?string} $state */
        $state = $this->getSchema('form')?->getState() ?? [];

        $user->update($state);

        Notification::make()
            ->title(__('Profile updated'))
            ->success()
            ->send();

        $this->redirect(static::getUrl(), navigate: false);
    }
}
