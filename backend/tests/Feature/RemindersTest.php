<?php

use App\Modules\Core\Models\AppNotification;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Maintenance\Services\OilChangeSchedule;
use App\Modules\Maintenance\Services\ReminderService;
use Laravel\Sanctum\Sanctum;

// Date de référence des tests : 15/12/2026.

function insure(Vehicle $vehicle, string $endsOn, ?int $amount = null): void
{
    test()->postJson("/api/v1/vehicles/{$vehicle->id}/insurances", [
        'insurer' => 'Assureur test', 'starts_on' => '2026-01-01', 'ends_on' => $endsOn, 'amount' => $amount,
    ])->assertCreated();
}

it('notifie l\'assurance à J-14, puis à J-7, puis à l\'expiration, une seule fois chacune', function () {
    $vehicle = Vehicle::factory()->create(['plate_number' => 'TX-001-AA']);
    actingAsAdmin();
    insure($vehicle, '2027-01-10');            // J-26 : rien
    $reminders = app(ReminderService::class);
    expect(AppNotification::count())->toBe(0);

    $this->travelTo('2026-12-27');             // J-14
    $reminders->run();
    $reminders->run();                         // idempotent
    expect(AppNotification::pluck('title')->all())->toBe(['Assurance · TX-001-AA · J-14']);

    $this->travelTo('2027-01-03');             // J-7
    $reminders->run();
    expect(AppNotification::count())->toBe(2)
        ->and(AppNotification::latest('id')->first()->severity)->toBe('critical');

    $this->travelTo('2027-01-11');             // expirée
    $reminders->run();
    expect(AppNotification::count())->toBe(3)->and(AppNotification::latest('id')->first()->type)->toBe('insurance_expired');
});

it('saisie tardive : seul le rappel le plus urgent est envoyé', function () {
    $vehicle = Vehicle::factory()->create();
    actingAsAdmin();
    insure($vehicle, '2026-12-20');            // J-5

    expect(AppNotification::pluck('key')->all())->toHaveCount(1)
        ->and(AppNotification::first()->key)->toEndWith(':7');
});

it('un renouvellement arrête les rappels et enregistre la prime comme dépense', function () {
    $vehicle = Vehicle::factory()->create();
    actingAsAdmin();
    insure($vehicle, '2026-12-25');            // J-10
    insure($vehicle, '2027-12-25', 200_000);   // renouvelée

    $this->getJson('/api/v1/insurances')->assertJsonPath('data.0.insurance.status', 'valid')->assertJsonPath('data.0.insurance.ends_on', '2027-12-25');
    $this->getJson('/api/v1/expenses?period=2026-01')->assertJsonPath('summary.total', 200_000);
});

it('calcule la vidange mensuelle : à faire, faite, en retard', function () {
    $vehicle = Vehicle::factory()->create(['oil_change_day' => 20, 'oil_schedule_since' => '2026-12-01']);
    $schedule = app(OilChangeSchedule::class);

    // Le 15/12 : vidange du 20/12 dans 5 jours.
    expect($schedule->for($vehicle))->toMatchArray(['due_on' => '2026-12-20', 'days_left' => 5, 'status' => 'due_soon']);

    // Vidange faite le 19/12 → prochaine échéance le 20/01.
    actingAsAdmin();
    $this->postJson("/api/v1/vehicles/{$vehicle->id}/maintenance", ['type' => 'oil_change', 'performed_on' => '2026-12-14', 'description' => 'Vidange'])->assertCreated();
    expect($schedule->for($vehicle->refresh())['due_on'])->toBe('2027-01-20');

    // Sans vidange en janvier, le 25/01 elle est en retard.
    $this->travelTo('2027-01-25');
    expect($schedule->for($vehicle))->toMatchArray(['due_on' => '2027-01-20', 'status' => 'overdue']);
});

it('notifie la vidange une semaine avant et en cas de retard', function () {
    Vehicle::factory()->create(['plate_number' => 'TX-002-BB', 'oil_change_day' => 20, 'oil_schedule_since' => '2026-12-01']);
    $reminders = app(ReminderService::class);

    $reminders->run();
    expect(AppNotification::pluck('title')->all())->toBe(['Vidange · TX-002-BB · J-5']);

    $this->travelTo('2026-12-22');
    $reminders->run();
    expect(AppNotification::latest('id')->first()->title)->toBe('Vidange en retard · TX-002-BB');
});

it('le calendrier de vidange se règle depuis l\'app et la liste se consulte', function () {
    $vehicle = Vehicle::factory()->create();
    actingAsManager();
    $this->patchJson("/api/v1/vehicles/{$vehicle->id}/oil-schedule", ['oil_change_day' => 18])
        ->assertOk()->assertJsonPath('data.schedule.due_on', '2026-12-18');
    $this->patchJson("/api/v1/vehicles/{$vehicle->id}/oil-schedule", ['oil_change_day' => 31])->assertUnprocessable();

    $this->getJson('/api/v1/oil-changes')->assertOk()->assertJsonPath('data.0.schedule.days_left', 3);
});

it('affiche les notifications avec un compteur de non lues par utilisateur', function () {
    $vehicle = Vehicle::factory()->create();
    $admin = actingAsAdmin();
    insure($vehicle, '2026-12-20');

    $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('data.0.read', false);
    $this->postJson('/api/v1/notifications/read-all')->assertNoContent();
    $this->getJson('/api/v1/notifications/unread')->assertJsonPath('unread', 0);

    actingAsManager();                         // un autre utilisateur n'a rien lu
    $this->getJson('/api/v1/notifications/unread')->assertJsonPath('unread', 1);
});

it('le lecteur voit vidanges, assurances et notifications sans pouvoir les modifier', function () {
    $vehicle = Vehicle::factory()->create();
    Sanctum::actingAs(User::factory()->create(['role' => 'viewer']), ['viewer']);

    $this->getJson('/api/v1/oil-changes')->assertOk();
    $this->getJson('/api/v1/insurances')->assertOk();
    $this->getJson('/api/v1/notifications')->assertOk();
    $this->patchJson("/api/v1/vehicles/{$vehicle->id}/oil-schedule", ['oil_change_day' => 10])->assertForbidden();
    $this->postJson("/api/v1/vehicles/{$vehicle->id}/insurances", ['insurer' => 'X', 'starts_on' => '2026-01-01', 'ends_on' => '2027-01-01'])->assertForbidden();
});

it('signale sur le tableau de bord les assurances et vidanges à surveiller', function () {
    Vehicle::factory()->create(['oil_change_day' => 18, 'oil_schedule_since' => '2026-12-01']);
    actingAsAdmin();

    $types = collect($this->getJson('/api/v1/alerts')->json('data'))->pluck('type');
    expect($types)->toContain('insurance_missing')->toContain('oil_change_due');
});
