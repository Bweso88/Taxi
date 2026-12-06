<?php

use App\Modules\Expense\Models\ExpenseCategory;
use App\Modules\Fleet\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config(['taxi.files_disk' => 's3']);
    Storage::fake('s3');
});

it('enregistre le justificatif sur le disque configuré et le sert au personnel', function () {
    $vehicle = Vehicle::factory()->create();
    actingAsManager();
    $id = $this->post('/api/v1/expenses', [
        'date' => '2026-12-03', 'vehicle_id' => $vehicle->id, 'amount' => 15_000,
        'expense_category_id' => ExpenseCategory::where('name', 'Lavage')->value('id'),
        'receipt' => UploadedFile::fake()->image('recu.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.has_receipt', true)->json('data.id');

    expect(Storage::disk('s3')->allFiles('receipts'))->toHaveCount(1);
    $this->get("/api/v1/expenses/{$id}/receipt")->assertOk();
});

it('garde la photo du véhicule privée, accessible par lien signé', function () {
    actingAsAdmin();
    $response = $this->post('/api/v1/vehicles', [
        'plate_number' => 'TX-100-AA', 'brand' => 'Toyota', 'model' => 'Corolla', 'fuel_type' => 'essence',
        'photo' => UploadedFile::fake()->image('taxi.jpg'),
    ], ['Accept' => 'application/json'])->assertCreated();

    expect(Storage::disk('s3')->allFiles('vehicles'))->toHaveCount(1);
    $url = $response->json('data.photo_url');
    $this->get($url)->assertOk();
    $this->get(strtok($url, '?'))->assertForbidden();
});

it('renvoie un message clair si le stockage refuse le fichier, au lieu d\'une erreur 500', function () {
    Storage::shouldReceive('disk')->andThrow(new RuntimeException('Missing region'));
    actingAsAdmin();

    $this->post('/api/v1/vehicles', [
        'plate_number' => 'TX-101-AA', 'brand' => 'Toyota', 'model' => 'Corolla', 'fuel_type' => 'essence',
        'photo' => UploadedFile::fake()->image('taxi.jpg'),
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photo');
});

it('diagnostique le stockage avec taxi:check-storage', function () {
    $this->artisan('taxi:check-storage')->expectsOutputToContain('Stockage OK')->assertSuccessful();
});
