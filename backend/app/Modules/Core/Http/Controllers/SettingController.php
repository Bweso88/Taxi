<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Setting;
use App\Modules\Tracking\Services\Tracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);

        return response()->json(['data' => Setting::allValues()]);
    }

    /** Le nouveau taux par défaut s'applique aux recettes saisies ensuite (les anciennes gardent leur taux). */
    public function update(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            Setting::DEFAULT_COMMISSION_RATE => ['sometimes', 'numeric', 'min:0', 'max:100'],
            Setting::COMPANY_NAME => ['sometimes', 'string', 'max:120'],
            Setting::MANAGER_PHONE => ['sometimes', 'nullable', 'string', 'max:30'],
            Setting::TRACKING_ENABLED => ['sometimes', 'boolean'],
            Setting::TRACKING_INTERVAL => ['sometimes', 'integer', 'min:1', 'max:60'],
        ]);
        if (array_key_exists(Setting::TRACKING_ENABLED, $data)) {
            $data[Setting::TRACKING_ENABLED] = filter_var($data[Setting::TRACKING_ENABLED], FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
            if ($data[Setting::TRACKING_ENABLED] === '0') {
                Tracking::closeOpenShifts();
            }
        }
        $old = Setting::allValues();
        foreach ($data as $key => $value) {
            Setting::put($key, $value === null ? null : (string) $value);
        }
        AuditLog::record(new Setting(['key' => 'settings']), 'updated', old: array_intersect_key($old, $data), new: $data);

        return response()->json(['data' => Setting::allValues()]);
    }

    public function audit(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $logs = AuditLog::with('user')->latest('id')
            ->when($request->string('type')->toString(), fn ($q, $t) => $q->where('auditable_type', 'like', "%{$t}%"))
            ->paginate(50);

        return response()->json($logs->through(fn ($l) => [
            'id' => $l->id,
            'user' => $l->user?->name,
            'action' => $l->action,
            'subject' => class_basename($l->auditable_type).' #'.$l->auditable_id,
            'old' => $l->old_values,
            'new' => $l->new_values,
            'reason' => $l->reason,
            'at' => $l->created_at?->toIso8601String(),
        ]));
    }
}
