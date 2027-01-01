<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Subject of the OpenID Connect sign-in; linked accounts have no password (App\Auth\OidcAccount).
            $table->string('oidc_sub')->nullable()->unique()->after('email');
            // "Later" on the banner offering to link the OIDC sign-in (AUTH_OIDC_NUDGE).
            $table->timestamp('oidc_nudge_dismissed_at')->nullable()->after('oidc_sub');
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['oidc_sub']);
            $table->dropColumn(['oidc_sub', 'oidc_nudge_dismissed_at']);
        });
    }
};
