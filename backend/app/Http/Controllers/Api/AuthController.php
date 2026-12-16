<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Empreinte bcrypt factice (coût 12, comme les vraies) : comparée quand
     * l'e-mail est inconnu, pour que la réponse prenne le même temps.
     */
    private const DUMMY_HASH = '$2y$12$YkAhIWpuVesyzCTQjScBi.4E1QO3ZeEuIeq7DVMlAOrrJXXeTvofG';

    /**
     * POST /api/auth/login
     * Vérifie les identifiants et délivre un jeton Sanctum.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $user = User::where('email', $credentials['email'])->first();

        // Le mot de passe est toujours vérifié, même pour un e-mail inconnu :
        // sans cela, une réponse plus rapide révélerait que le compte n'existe pas.
        $passwordMatches = Hash::check($credentials['password'], $user?->password ?? self::DUMMY_HASH);

        if (! $user || ! $passwordMatches) {
            Log::channel('security')->notice('Échec de connexion', [
                'email' => $credentials['email'],
                'ip' => $request->ip(),
            ]);

            // Même message que l'email existe ou non : on ne révèle pas
            // quels comptes existent.
            throw ValidationException::withMessages([
                'email' => 'Identifiants invalides.',
            ]);
        }

        if (! $user->canAccessPlatform()) {
            Log::channel('security')->warning('Connexion refusée : compte ou exploitation désactivé', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);

            abort(403, 'Ce compte ou son exploitation est désactivé.');
        }

        $expiresAt = now()->addMinutes(config('sanctum.expiration'));
        $token = $user->createToken($credentials['device_name'] ?? 'kisoa-web', ['*'], $expiresAt);

        Log::channel('security')->info('Connexion réussie', [
            'user_id' => $user->id,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new UserResource($user->load('farm')),
        ]);
    }

    /**
     * GET /api/auth/me
     * Profil de l'utilisateur connecté.
     */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('farm'));
    }

    /**
     * POST /api/auth/logout
     * Révoque uniquement le jeton utilisé pour cette requête
     * (les autres appareils restent connectés).
     */
    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
