<?php

namespace App\Modules\Identity\Actions;

use App\Modules\Core\Support\Phone;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Connexion par e-mail ou téléphone et mot de passe, puis émission d'un jeton par appareil.
 */
class AuthenticateUser
{
    public function __invoke(string $identifier, string $password, string $deviceName): array
    {
        $identifier = trim($identifier);
        $field = str_contains($identifier, '@') ? 'email' : 'phone';
        $user = User::where($field, $field === 'email' ? mb_strtolower($identifier) : Phone::normalize($identifier))->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['identifier' => 'Identifiant ou mot de passe incorrect.']);
        }

        if (! $user->is_active || ($user->isDriver() && ! $user->driver)) {
            throw ValidationException::withMessages(['identifier' => 'Ce compte est désactivé. Contactez le propriétaire.']);
        }

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return [$user, $user->createToken($deviceName, [$user->role->value])->plainTextToken];
    }
}
