<?php

namespace App\Modules\Fleet\Actions;

use App\Modules\Fleet\Enums\DriverStatus;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Crée ou met à jour un chauffeur et, si un mot de passe est fourni, son compte de connexion
 * (rôle chauffeur, identifiant = téléphone et/ou e-mail).
 */
class SaveDriver
{
    public function __invoke(array $data, ?Driver $driver = null): Driver
    {
        return DB::transaction(function () use ($data, $driver) {
            $account = array_intersect_key($data, array_flip(['email', 'password']));
            $fields = array_diff_key($data, $account);

            $driver ??= new Driver;
            $driver->fill($fields)->save();

            $user = $driver->user;
            if (! empty($account['password']) || ($user && array_key_exists('email', $account))) {
                $user ??= new User(['role' => Role::Driver]);
                $user->fill(array_filter([
                    'name' => $driver->fullName(),
                    'phone' => $driver->phone,
                    'email' => $account['email'] ?? $user->email,
                    'password' => $account['password'] ?? null,
                ], fn ($v) => $v !== null));
                $user->save();
                $driver->user()->associate($user)->save();
            }

            if ($user) {
                $user->update(['name' => $driver->fullName(), 'phone' => $driver->phone, 'is_active' => $driver->status === DriverStatus::Active]);
                if ($driver->status !== DriverStatus::Active) {
                    $user->tokens()->delete();
                }
            }

            return $driver->refresh();
        });
    }
}
