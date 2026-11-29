<?php

use App\Modules\Identity\Models\User;

it('connecte un utilisateur par e-mail ou téléphone et renvoie son profil', function () {
    $user = User::factory()->admin()->create(['email' => 'owner@example.com', 'phone' => '+242061234567']);

    $this->postJson('/api/v1/auth/login', ['identifier' => 'OWNER@example.com', 'password' => 'password', 'device_name' => 'test'])
        ->assertOk()->assertJsonPath('user.role', 'admin')->assertJsonStructure(['token', 'settings' => ['default_commission_rate']]);

    $this->postJson('/api/v1/auth/login', ['identifier' => '+242061234567', 'password' => 'password', 'device_name' => 'test'])->assertOk();
    $this->postJson('/api/v1/auth/login', ['identifier' => 'owner@example.com', 'password' => 'mauvais', 'device_name' => 'test'])
        ->assertUnprocessable()->assertJsonPath('errors.identifier.0', 'Identifiant ou mot de passe incorrect.');
});

it('refuse un compte désactivé', function () {
    User::factory()->manager()->create(['email' => 'off@example.com', 'is_active' => false]);

    $this->postJson('/api/v1/auth/login', ['identifier' => 'off@example.com', 'password' => 'password', 'device_name' => 'test'])->assertUnprocessable();
});

it('réserve la gestion des véhicules au propriétaire', function () {
    actingAsManager();
    $this->postJson('/api/v1/vehicles', ['plate_number' => 'AB-123-CD', 'brand' => 'Toyota', 'model' => 'Corolla', 'fuel_type' => 'essence'])->assertForbidden();

    actingAsAdmin();
    $this->postJson('/api/v1/vehicles', ['plate_number' => 'ab-123-cd', 'brand' => 'Toyota', 'model' => 'Corolla', 'fuel_type' => 'essence'])
        ->assertCreated()->assertJsonPath('data.plate_number', 'AB-123-CD')->assertJsonPath('data.status', 'active');
});

it('limite un chauffeur à ses propres données', function () {
    $me = driverWithVehicle();
    $other = driverWithVehicle();
    actingAsDriver($me);

    $this->getJson('/api/v1/vehicles')->assertForbidden();
    $this->getJson('/api/v1/dashboard')->assertForbidden();
    $this->getJson("/api/v1/drivers/{$other->id}")->assertForbidden();
    $this->getJson("/api/v1/drivers/{$me->id}")->assertOk();
    $this->getJson('/api/v1/me/dashboard')->assertOk()->assertJsonPath('data.driver.id', $me->id);
});

it('interdit l\'espace chauffeur au personnel', function () {
    actingAsAdmin();
    $this->getJson('/api/v1/me/dashboard')->assertForbidden();
});

it('crée un chauffeur avec son compte de connexion', function () {
    actingAsAdmin();
    $this->postJson('/api/v1/drivers', [
        'first_name' => 'Jean', 'last_name' => 'Mabiala', 'phone' => '+242 06 555 00 00', 'password' => 'secret123', 'commission_rate' => 25,
    ])->assertCreated()->assertJsonPath('data.has_account', true);

    // Le chauffeur peut saisir son numéro au format local.
    $this->postJson('/api/v1/auth/login', ['identifier' => '06 555 00 00', 'password' => 'secret123', 'device_name' => 'tel'])
        ->assertOk()->assertJsonPath('user.role', 'driver')->assertJsonPath('driver.full_name', 'Jean Mabiala');
});
