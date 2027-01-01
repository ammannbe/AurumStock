<?php

namespace App\Console\Commands;

use App\Auth\OidcAccount;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Way back to the local login when the OIDC provider is gone (or for a single account without
 * access to it). The app has no "Forgot password", so the command asks for a new password per
 * account; hand it over to the user, who can change it under "Change Password".
 */
class UnlinkOidc extends Command
{
    protected $signature = 'users:unlink-oidc {emails?* : E-mail addresses of the accounts} {--all : Every linked account}';

    protected $description = 'Unlink accounts from the OIDC sign-in and give them a new password';

    public function handle(OidcAccount $accounts): int
    {
        $emails = (array) $this->argument('emails');

        if ($emails === [] && ! $this->option('all')) {
            $this->error('Name e-mail addresses or use --all.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('The command asks for a new password per account, run it interactively.');

            return self::FAILURE;
        }

        $users = User::query()
            ->whereNotNull('oidc_sub')
            ->unless($this->option('all'), fn ($query) => $query->whereIn('email', $emails))
            ->get();

        if ($users->isEmpty()) {
            $this->warn('No linked account found.');

            return self::SUCCESS;
        }

        if ($this->option('all') && ! $this->confirm("Unlink {$users->count()} account(s)?", true)) {
            return self::FAILURE;
        }

        foreach ($users as $user) {
            $accounts->unlink($user, $this->askPassword($user));
            $this->info("Unlinked {$user->email}.");
        }

        return self::SUCCESS;
    }

    private function askPassword(User $user): string
    {
        while (true) {
            $password = (string) $this->secret("New password for {$user->email}");
            $confirmation = (string) $this->secret('Repeat the password');

            $validator = Validator::make(
                ['password' => $password, 'password_confirmation' => $confirmation],
                ['password' => ['required', 'confirmed', Password::min(8)]],
            );

            if (! $validator->fails()) {
                return $password;
            }

            $this->error($validator->errors()->first('password'));
        }
    }
}
