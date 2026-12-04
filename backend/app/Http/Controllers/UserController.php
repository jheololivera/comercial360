<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ManageUsers;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(User::query()->orderBy('name')->orderBy('id')->paginate(20));
    }

    public function store(SaveUserRequest $request): UserResource
    {
        return new UserResource(User::create($request->validated()));
    }

    public function update(SaveUserRequest $request, User $user, ManageUsers $users): UserResource
    {
        return new UserResource($users->update($user, $request->validated()));
    }
}
