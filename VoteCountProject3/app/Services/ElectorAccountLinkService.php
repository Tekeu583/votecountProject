<?php

namespace App\Services;

use App\Models\Elector;
use App\Models\User;
use App\Services\RoleService;

class ElectorAccountLinkService
{
    public static function linkIfAccountExists(Elector $elector): void
    {
        if ($elector->user_id || ! $elector->email) {
            return;
        }

        $user = self::findVerifiedUser($elector->email);
        if ($user) {
            self::link($elector, $user);
        }
    }

    public static function linkExistingElectorsToUser(User $user): void
    {
        $hasElectors = Elector::query()
            ->whereRaw('LOWER(email) = LOWER(?)', [$user->email])
            ->exists();

        if ($hasElectors) {
            RoleService::assignRoleToUser($user, 'voter');
        }

        Elector::query()
            ->whereNull('user_id')
            ->whereRaw('LOWER(email) = LOWER(?)', [$user->email])
            ->get()
            ->each(fn (Elector $elector) => self::link($elector, $user));
    }

    private static function findVerifiedUser(string $email): ?User
    {
        return User::query()
            ->whereNotNull('email_verified_at')
            ->whereRaw('LOWER(email) = LOWER(?)', [$email])
            ->first();
    }

    private static function link(Elector $elector, User $user): void
    {
        $elector->update(['user_id' => $user->id]);
        RoleService::assignRoleToUser($user, 'voter');
    }
}