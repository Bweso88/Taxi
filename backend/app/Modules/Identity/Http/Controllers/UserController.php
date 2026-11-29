<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Http\Requests\UserRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/** Gestion des comptes du personnel (propriétaire uniquement). */
class UserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('manageUsers', User::class);

        return UserResource::collection(User::with('driver')->orderBy('role')->orderBy('name')->get());
    }

    public function store(UserRequest $request): UserResource
    {
        $this->authorize('manageUsers', User::class);

        return UserResource::make(User::create($request->validated()));
    }

    public function update(UserRequest $request, User $user): UserResource
    {
        $this->authorize('manageUsers', User::class);

        if ($user->is($request->user()) && ($request->has('role') || $request->boolean('is_active', true) === false)) {
            throw ValidationException::withMessages(['role' => 'Vous ne pouvez pas modifier votre propre rôle ni désactiver votre compte.']);
        }

        $data = array_filter($request->validated(), fn ($v, $k) => $k !== 'password' || filled($v), ARRAY_FILTER_USE_BOTH);
        $user->update($data);
        if ($user->wasChanged('is_active') && ! $user->is_active) {
            $user->tokens()->delete();
        }

        return UserResource::make($user);
    }
}
