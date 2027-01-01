{{-- Above the login form of both panels (App\Filament\Auth\Login); the admin panel's button returns to /admin. --}}
{{-- Inline styles: the panels use Filament's prebuilt CSS, which lacks most Tailwind utilities. --}}
@if (config('login.oidc.enabled'))
    @php($provider = App\Auth\OidcLabel::get())
    @php($panel = filament()->getCurrentPanel()?->getId() ?? 'user')
    <div style="display: flex; flex-direction: column; row-gap: 1rem;">
        <x-filament::button
            tag="a"
            :href="App\Auth\OidcEntry::url($panel)"
            color="gray"
            icon="heroicon-o-key"
            size="lg"
            data-oidc-login
        >
            {{ __('Sign in with :provider', ['provider' => $provider]) }}
        </x-filament::button>

        @if (config('login.oidc.signup_url'))
            <p style="margin: 0; text-align: center; font-size: 0.875rem; color: var(--gray-500);">
                {{ __('No :provider account yet?', ['provider' => $provider]) }}
                <x-filament::link :href="config('login.oidc.signup_url')">{{ __('Create one') }}</x-filament::link>
            </p>
        @endif

        {{-- The divider only while the password form is shown (Login::showsLocalLogin(), also on Livewire updates). --}}
        @php($login = Livewire\Livewire::current())
        @if (! $login instanceof App\Filament\Auth\Login || $login->showsLocalLogin())
            <div style="display: flex; align-items: center; column-gap: 0.75rem; font-size: 0.875rem; color: var(--gray-500);">
                <span style="height: 1px; flex: 1; background: currentColor; opacity: 0.3;"></span>
                {{ __('or') }}
                <span style="height: 1px; flex: 1; background: currentColor; opacity: 0.3;"></span>
            </div>
        @endif
    </div>
@endif
