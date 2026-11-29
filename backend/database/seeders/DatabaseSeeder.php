<?php

namespace Database\Seeders;

use App\Modules\Core\Models\Setting;
use App\Modules\Expense\Enums\ExpenseGroup;
use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Seeder;

/**
 * Données de base (production comprise) : paramètres, catégories de dépenses et compte du
 * propriétaire défini par TAXI_ADMIN_EMAIL / TAXI_ADMIN_PASSWORD.
 * Données de démonstration : `php artisan db:seed --class=DemoSeeder`.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Setting::DEFAULTS as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }

        foreach (ExpenseGroup::cases() as $group) {
            foreach ($group->defaultCategories() as $name) {
                ExpenseCategory::firstOrCreate(['group' => $group, 'name' => $name]);
            }
        }

        $email = env('TAXI_ADMIN_EMAIL');
        $password = env('TAXI_ADMIN_PASSWORD');
        if ($email && $password && ! User::where('email', $email)->exists()) {
            User::create(['name' => env('TAXI_ADMIN_NAME', 'Propriétaire'), 'email' => $email, 'password' => $password, 'role' => Role::Admin]);
            $this->command?->info("Compte propriétaire créé : {$email}");
        } elseif (! $email) {
            $this->command?->warn('TAXI_ADMIN_EMAIL / TAXI_ADMIN_PASSWORD non définis : aucun compte propriétaire créé.');
        }
    }
}
