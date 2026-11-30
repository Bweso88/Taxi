<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\AppNotification;
use App\Modules\Maintenance\Services\ReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Notifications de rappel du personnel. Les rappels sont aussi recalculés à la consultation :
 * ils arrivent même si le planificateur quotidien n'est pas activé sur le serveur.
 */
class NotificationController extends Controller
{
    public function index(Request $request, ReminderService $reminders): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);
        $reminders->run();
        $userId = $request->user()->id;

        $notifications = AppNotification::with('vehicle')
            ->with(['readers' => fn ($q) => $q->where('users.id', $userId)])
            ->latest('id')->limit(100)->get();

        return response()->json([
            'data' => $notifications->map(fn (AppNotification $n) => [
                'id' => $n->id,
                'type' => $n->type,
                'severity' => $n->severity,
                'title' => $n->title,
                'body' => $n->body,
                'vehicle_id' => $n->vehicle_id,
                'due_on' => $n->due_on?->toDateString(),
                'created_at' => $n->created_at?->toIso8601String(),
                'read' => $n->readers->isNotEmpty(),
            ]),
            'unread' => $this->unreadCount($userId),
        ]);
    }

    public function unread(Request $request, ReminderService $reminders): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);
        $reminders->run();

        return response()->json(['unread' => $this->unreadCount($request->user()->id)]);
    }

    public function readAll(Request $request): Response
    {
        abort_unless($request->user()->isStaff(), 403);
        $userId = $request->user()->id;
        $ids = AppNotification::whereDoesntHave('readers', fn ($q) => $q->where('users.id', $userId))->pluck('id');
        DB::table('app_notification_reads')->insert($ids->map(fn ($id) => ['app_notification_id' => $id, 'user_id' => $userId, 'read_at' => now()])->all());

        return response()->noContent();
    }

    private function unreadCount(int $userId): int
    {
        return AppNotification::whereDoesntHave('readers', fn ($q) => $q->where('users.id', $userId))->count();
    }
}
