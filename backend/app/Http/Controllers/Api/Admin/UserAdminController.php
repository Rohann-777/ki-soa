<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserAccountRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Admin\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Administration des comptes et des rôles.
 * Pas de suppression : un compte se désactive (son historique est conservé,
 * et les mouvements de stock scellés le référencent).
 */
class UserAdminController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    /** GET /api/admin/users?farm_id=&role=&active=&search= */
    public function index(Request $request): AnonymousResourceCollection
    {
        $users = User::query()
            ->with('farm:id,name')
            ->when($request->integer('farm_id'), fn ($q, $id) => $q->where('farm_id', $id))
            ->when($request->query('role'), fn ($q, $role) => $q->where('role', $role))
            ->when($request->has('active'), fn ($q) => $q->where('is_active', $request->boolean('active')))
            ->when($request->string('search')->trim()->value(), fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return UserResource::collection($users);
    }

    /** POST /api/admin/users */
    public function store(UserAccountRequest $request): JsonResponse
    {
        $user = $this->accounts->create($request->validated(), $request->user());

        return (new UserResource($user->load('farm')))->response()->setStatusCode(201);
    }

    /** GET /api/admin/users/{user} */
    public function show(User $user): UserResource
    {
        return new UserResource($user->load('farm'));
    }

    /** PATCH /api/admin/users/{user} : identité, mot de passe, rôle, activation */
    public function update(UserAccountRequest $request, User $user): UserResource
    {
        $user = $this->accounts->update($user, $request->validated(), $request->user());

        return new UserResource($user->load('farm'));
    }
}
