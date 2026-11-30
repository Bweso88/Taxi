<?php

use App\Modules\Core\Models\AppNotification;
use App\Modules\Identity\Models\User;
use App\Modules\Maintenance\Services\ReminderService;
use Laravel\Sanctum\Sanctum;

// Date de référence des tests : 15/12/2026.

function borrow(array $overrides = []): array
{
    return test()->postJson('/api/v1/business-debts', [
        'creditor' => 'Banque test', 'purpose' => 'Achat taxi', 'principal' => 1_000_000, 'total_to_repay' => 1_100_000,
        'started_on' => '2026-11-01', 'installments_count' => 4, 'first_due_on' => '2026-12-20', ...$overrides,
    ])->assertCreated()->json('data');
}

it('génère un plan de remboursement mensuel avec l\'arrondi sur la dernière échéance', function () {
    actingAsAdmin();
    $debt = borrow(['total_to_repay' => 1_000_001, 'installments_count' => 3]);

    expect(collect($debt['installments'])->pluck('amount')->all())->toBe([333_333, 333_333, 333_335])
        ->and(collect($debt['installments'])->pluck('due_on')->all())->toBe(['2026-12-20', '2027-01-20', '2027-02-20'])
        ->and($debt['interest'])->toBe(1);
});

it('accepte un échéancier détaillé et vérifie son total', function () {
    actingAsAdmin();
    borrow(['installments' => [['due_on' => '2027-01-10', 'amount' => 600_000], ['due_on' => '2027-03-10', 'amount' => 500_000]]]);

    $this->postJson('/api/v1/business-debts', [
        'creditor' => 'X', 'purpose' => 'Y', 'principal' => 1_000_000, 'started_on' => '2026-11-01',
        'installments' => [['due_on' => '2027-01-10', 'amount' => 400_000]],
    ])->assertUnprocessable()->assertJsonValidationErrors('installments');
});

it('impute les remboursements aux échéances et calcule le reste dû', function () {
    actingAsAdmin();
    $debt = borrow();                          // 4 × 275 000
    $pay = fn (int $amount) => $this->postJson("/api/v1/business-debts/{$debt['id']}/payments", [
        'amount' => $amount, 'paid_on' => '2026-12-10', 'method' => 'bank_transfer',
    ]);

    $data = $pay(400_000)->assertCreated()->json('data');
    expect($data['paid'])->toBe(400_000)->and($data['remaining'])->toBe(700_000)
        ->and(collect($data['installments'])->pluck('status')->all())->toBe(['paid', 'partial', 'upcoming', 'upcoming'])
        ->and($data['installments'][1]['remaining'])->toBe(150_000);

    $pay(800_000)->assertUnprocessable()->assertJsonValidationErrors('amount');   // dépasse le reste dû
});

it('rappelle chaque échéance 7 jours avant puis en cas d\'impayé', function () {
    actingAsAdmin();
    borrow();                                  // échéance le 20/12 : J-5
    $reminders = app(ReminderService::class);
    $reminders->run();
    expect(AppNotification::where('type', 'debt_installment_due')->count())->toBe(1);

    $this->travelTo('2026-12-22');
    $reminders->run();
    $reminders->run();
    expect(AppNotification::where('type', 'debt_installment_overdue')->pluck('title')->all())->toBe(['Échéance impayée · Banque test']);
});

it('n\'est pas une dépense : le résultat ne change pas, la caisse si', function () {
    actingAsAdmin();
    $debt = borrow();
    $this->postJson("/api/v1/business-debts/{$debt['id']}/payments", ['amount' => 275_000, 'paid_on' => '2026-12-10', 'method' => 'cash']);

    $this->getJson('/api/v1/dashboard?period=2026-12')
        ->assertJsonPath('data.kpis.expenses_month', 0)
        ->assertJsonPath('data.kpis.business_debts_total', 825_000)
        ->assertJsonPath('data.kpis.business_debts_due_month', 0);   // échéance de décembre déjà payée
    $cash = $this->getJson('/api/v1/reports/cash?period=2026-12')->json('data');
    expect($cash['totals']['loans'])->toBe(275_000);
    $this->getJson('/api/v1/reports/business_debts?period=2026-12')->assertOk()->assertJsonPath('data.rows.0.remaining', 825_000);
});

it('réserve la gestion des dettes au propriétaire, consultables par le lecteur', function () {
    actingAsAdmin();
    $debt = borrow();

    actingAsManager();
    $this->getJson('/api/v1/business-debts')->assertOk();
    $this->postJson("/api/v1/business-debts/{$debt['id']}/payments", ['amount' => 1000, 'paid_on' => '2026-12-10', 'method' => 'cash'])->assertForbidden();

    Sanctum::actingAs(User::factory()->create(['role' => 'viewer']), ['viewer']);
    $this->getJson("/api/v1/business-debts/{$debt['id']}")->assertOk()->assertJsonPath('data.remaining', 1_100_000);
    $this->postJson('/api/v1/business-debts', [])->assertForbidden();
});

it('annule un remboursement avec motif et rétablit le reste dû', function () {
    actingAsAdmin();
    $debt = borrow();
    $data = $this->postJson("/api/v1/business-debts/{$debt['id']}/payments", ['amount' => 100_000, 'paid_on' => '2026-12-10', 'method' => 'cash'])->json('data');

    $this->postJson("/api/v1/business-debt-payments/{$data['payments'][0]['id']}/cancel", ['reason' => 'Erreur de saisie'])
        ->assertOk()->assertJsonPath('data.remaining', 1_100_000);
    $this->postJson("/api/v1/business-debts/{$debt['id']}/cancel", ['reason' => 'Doublon'])->assertOk();
    $this->getJson('/api/v1/business-debts')->assertJsonCount(0, 'data');
});
