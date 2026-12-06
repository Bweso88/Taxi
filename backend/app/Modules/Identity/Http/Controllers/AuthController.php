<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Fleet\Http\Resources\DriverResource;
use App\Modules\Identity\Actions\AuthenticateUser;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function login(LoginRequest $request, AuthenticateUser $authenticate): JsonResponse
    {
        [$user, $token] = $authenticate($request->string('identifier'), $request->string('password'), $request->string('device_name'));

        return response()->json(['token' => $token, 'token_type' => 'Bearer', ...$this->profile($user)]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->profile($request->user()));
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function profile(User $user): array
    {
        $user->load('driver.currentAssignment.vehicle');

        return [
            'user' => UserResource::make($user),
            'driver' => $user->driver ? DriverResource::make($user->driver) : null,
            'settings' => [
                'company_name' => Setting::get(Setting::COMPANY_NAME),
                'manager_phone' => Setting::get(Setting::MANAGER_PHONE),
                'default_commission_rate' => Setting::defaultCommissionRate(),
                'currency' => 'XAF',
                'tracking_enabled' => Setting::get(Setting::TRACKING_ENABLED) === '1',
            ],
        ];
    }
}
