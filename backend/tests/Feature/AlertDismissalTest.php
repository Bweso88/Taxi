<?php

use App\Modules\Fleet\Models\Vehicle;

it('masque les alertes pour l\'utilisateur, sans toucher aux données', function () {
    Vehicle::factory()->count(2)->create();           // 2 alertes « assurance non renseignée »
    actingAsAdmin();
    $alerts = collect($this->getJson('/api/v1/alerts')->json('data'));
    expect($alerts->where('type', 'insurance_missing'))->toHaveCount(2);

    $this->postJson('/api/v1/alerts/dismiss', ['keys' => [$alerts->first()['key']]])->assertOk();
    expect($this->getJson('/api/v1/alerts')->json('data'))->toHaveCount($alerts->count() - 1);

    // Tout effacer, puis le tableau de bord n'en montre plus.
    $this->postJson('/api/v1/alerts/dismiss', ['keys' => $alerts->pluck('key')->all()])->assertOk();
    $this->getJson('/api/v1/dashboard')->assertJsonCount(0, 'data.alerts')->assertJsonPath('data.alerts_hidden', $alerts->count());
    expect(Vehicle::count())->toBe(2);

    // Un autre utilisateur les voit toujours ; on peut les réafficher.
    actingAsManager();
    expect($this->getJson('/api/v1/alerts')->json('data'))->toHaveCount($alerts->count());
});

it('réaffiche une alerte masquée quand la situation change', function () {
    $vehicle = Vehicle::factory()->create(['oil_change_day' => 20, 'oil_schedule_since' => '2026-12-01']);
    actingAsAdmin();
    $key = collect($this->getJson('/api/v1/alerts')->json('data'))->firstWhere('type', 'oil_change_due')['key'];
    $this->postJson('/api/v1/alerts/dismiss', ['keys' => [$key]]);
    expect(collect($this->getJson('/api/v1/alerts')->json('data'))->where('type', 'oil_change_due'))->toHaveCount(0);

    $this->travelTo('2026-12-22');                        // la vidange passe en retard : nouvelle alerte
    expect(collect($this->getJson('/api/v1/alerts')->json('data'))->pluck('type'))->toContain('oil_change_overdue');

    $this->postJson('/api/v1/alerts/restore')->assertOk();
});
