<?php

namespace App\Modules\Core\Jobs;

use App\Modules\Core\Models\AppNotification;
use App\Modules\Core\Models\DeviceToken;
use App\Modules\Core\Services\FcmClient;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envoie une notification de rappel sur les téléphones du personnel (propriétaire, gestionnaires,
 * lecteurs). Les jetons refusés par Firebase (application désinstallée…) sont supprimés.
 * Une erreur d'envoi n'empêche jamais la création de la notification dans l'application.
 */
class SendPushNotification
{
    use Dispatchable;

    public function __construct(public int $notificationId) {}

    public function handle(FcmClient $fcm): void
    {
        if (! $fcm->isConfigured()) {
            return;
        }
        $notification = AppNotification::find($this->notificationId);
        if (! $notification) {
            return;
        }

        $tokens = DeviceToken::whereHas('user', fn ($q) => $q->where('is_active', true)
            ->whereIn('role', [Role::Admin->value, Role::Manager->value, Role::Viewer->value]))->get();

        foreach ($tokens as $device) {
            try {
                $result = $fcm->send($device->token, $notification->title, $notification->body, [
                    'type' => $notification->type,
                    'notification_id' => $notification->id,
                    'vehicle_id' => $notification->vehicle_id ?? '',
                    'route' => '/staff/notifications',
                ]);
                if ($result === 'invalid') {
                    $device->delete();
                }
            } catch (Throwable $e) {
                Log::warning('Échec de l\'envoi push', ['device' => $device->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
