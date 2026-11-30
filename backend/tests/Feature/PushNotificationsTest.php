<?php

use App\Modules\Core\Models\DeviceToken;
use App\Modules\Core\Services\FcmClient;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Maintenance\Services\ReminderService;
use Illuminate\Support\Facades\Http;

/** Configure un faux compte de service avec une vraie clé RSA (signature JWT réelle). */
function fakeFirebase(): void
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);
    config([
        'services.firebase.project_id' => 'taxi-test',
        'services.firebase.client_email' => 'push@taxi-test.iam.gserviceaccount.com',
        // Collée comme dans Laravel Cloud : retours à la ligne sous forme de « \n » littéraux.
        'services.firebase.private_key' => str_replace("\n", '\n', $pem),
    ]);
    Http::fake([
        FcmClient::TOKEN_URL => Http::response(['access_token' => 'jeton-oauth', 'expires_in' => 3600]),
        'fcm.googleapis.com/*' => Http::sequence()
            ->push(['name' => 'projects/taxi-test/messages/1'])
            ->push(['error' => ['status' => 'UNREGISTERED', 'message' => 'Requested entity was not found.']], 404)
            ->whenEmpty(Http::response(['name' => 'ok'])),
    ]);
}

it('enregistre le téléphone de l\'utilisateur connecté', function () {
    $admin = actingAsAdmin();
    $this->postJson('/api/v1/devices', ['token' => 'jeton-telephone', 'platform' => 'android'])->assertCreated();
    $this->postJson('/api/v1/devices', ['token' => 'jeton-telephone'])->assertCreated();   // pas de doublon

    expect(DeviceToken::where('user_id', $admin->id)->count())->toBe(1);
    $this->deleteJson('/api/v1/devices', ['token' => 'jeton-telephone'])->assertNoContent();
    expect(DeviceToken::count())->toBe(0);
});

it('envoie chaque nouveau rappel en push au personnel et supprime les jetons invalides', function () {
    fakeFirebase();
    $owner = User::factory()->admin()->create();
    $viewer = User::factory()->create(['role' => 'viewer']);
    $driver = driverWithVehicle()->user;
    DeviceToken::create(['user_id' => $owner->id, 'token' => 'tel-proprietaire']);
    DeviceToken::create(['user_id' => $viewer->id, 'token' => 'tel-desinstalle']);
    DeviceToken::create(['user_id' => $driver->id, 'token' => 'tel-chauffeur']);
    Vehicle::factory()->create(['plate_number' => 'TX-PUSH', 'oil_change_day' => 20, 'oil_schedule_since' => '2026-12-01']);

    app(ReminderService::class)->run();        // vidange à J-5 → 1 rappel
    app(ReminderService::class)->run();        // déjà envoyé : rien

    $sent = Http::recorded(fn ($request) => str_contains($request->url(), 'messages:send'))->values();
    expect($sent)->toHaveCount(2);             // propriétaire + lecteur, jamais le chauffeur
    [$request] = $sent[0];
    expect($request->url())->toBe('https://fcm.googleapis.com/v1/projects/taxi-test/messages:send')
        ->and($request->header('Authorization')[0])->toBe('Bearer jeton-oauth')
        ->and($request['message']['notification']['title'])->toBe('Vidange · TX-PUSH · J-5')
        ->and($request['message']['data']['route'])->toBe('/staff/notifications');

    // Jeton OAuth : JWT signé RS256 avec le compte de service.
    $assertion = Http::recorded(fn ($r) => $r->url() === FcmClient::TOKEN_URL)->first()[0]['assertion'];
    $claims = json_decode(base64_decode(strtr(explode('.', $assertion)[1], '-_', '+/')), true);
    expect($claims['iss'])->toBe('push@taxi-test.iam.gserviceaccount.com')
        ->and($claims['scope'])->toBe('https://www.googleapis.com/auth/firebase.messaging');

    expect(DeviceToken::pluck('token')->all())->toEqualCanonicalizing(['tel-proprietaire', 'tel-chauffeur']);
});

it('sans configuration Firebase, les rappels restent dans l\'application', function () {
    Http::fake();
    $owner = User::factory()->admin()->create();
    DeviceToken::create(['user_id' => $owner->id, 'token' => 'tel']);
    Vehicle::factory()->create(['oil_change_day' => 20, 'oil_schedule_since' => '2026-12-01']);

    expect(app(ReminderService::class)->run())->toBe(1);
    Http::assertNothingSent();
});

it('accepte aussi le fichier JSON du compte de service (brut ou base64)', function () {
    $json = json_encode(['project_id' => 'p', 'client_email' => 'e@p.iam.gserviceaccount.com', 'private_key' => 'k']);
    config(['services.firebase.credentials' => base64_encode($json)]);
    expect(app(FcmClient::class)->credentials()['project_id'])->toBe('p');

    config(['services.firebase.credentials' => $json]);
    expect(app(FcmClient::class)->isConfigured())->toBeTrue();
});
