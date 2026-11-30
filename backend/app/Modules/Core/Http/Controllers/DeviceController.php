<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Enregistrement du téléphone pour les notifications push (appelé par l'app après la connexion). */
class DeviceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['nullable', 'in:android,ios'],
        ]);

        // Un téléphone appartient au dernier utilisateur connecté.
        DeviceToken::updateOrCreate(['token' => $data['token']], [
            'user_id' => $request->user()->id,
            'platform' => $data['platform'] ?? 'android',
            'last_seen_at' => now(),
        ]);

        return response()->json(['registered' => true], 201);
    }

    public function destroy(Request $request): Response
    {
        $request->validate(['token' => ['required', 'string', 'max:512']]);
        DeviceToken::where('token', $request->input('token'))->where('user_id', $request->user()->id)->delete();

        return response()->noContent();
    }
}
