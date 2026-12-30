<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Notifications\SuperadminInvitation;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Creates a platform (Mister Co.) administrator: no tenant, random password,
 * and an email to set their own. Like every account, never self-registered.
 */
final class InviteSuperadmin
{
    public function handle(string $name, string $email): User
    {
        $user = new User([
            'name' => $name,
            'email' => $email,
            'password' => Str::password(40),
        ]);
        $user->tenant_id = null;
        $user->is_superadmin = true;
        $user->save();

        DB::afterCommit(function () use ($user): void {
            /** @var PasswordBroker $broker */
            $broker = Password::broker();
            $user->notify(new SuperadminInvitation($broker->createToken($user)));
        });

        return $user;
    }
}
