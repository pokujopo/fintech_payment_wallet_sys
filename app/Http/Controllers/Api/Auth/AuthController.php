<?php

namespace App\Http\Controllers\Api\Auth;

use App\Domain\Wallet\Services\AccountService;
use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    public function __construct(
        private readonly AccountService $accountService,
    ) {}

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'phone_number' => [
                'required',
                'string',
                'regex:/^255\d{9}$/',
                'unique:users,phone_number',
            ],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $result = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'phone_number' => $validated['phone_number'],
                'password' => Hash::make($validated['password']),
                'role' => 'customer',
                'status' => 'active',
            ]);

            $wallet = Wallet::create([
                'user_id' => $user->id,
                'currency' => Currency::TZS,
                'balance' => '0.0000',
                'status' => 'active',
            ]);

            $account = $this->accountService->walletAccount($wallet);

            return [
                'user' => $user,
                'wallet' => $wallet,
                'account' => $account,
            ];
        });

        $token = $result['user']
            ->createToken('wallet-api')
            ->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Registration successful.',
            'data' => [
                'user' => $result['user'],
                'wallet' => $result['wallet'],
                'account' => $result['account'],
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone_number' => [
                'required',
                'string',
                'regex:/^255\d{9}$/',
            ],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()
            ->where('phone_number', $validated['phone_number'])
            ->first();

        if (
            ! $user ||
            ! Hash::check($validated['password'], $user->password)
        ) {
            throw ValidationException::withMessages([
                'phone_number' => [
                    'The provided credentials are incorrect.',
                ],
            ]);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'User account is not active.',
            ], 403);
        }

        $user->tokens()->delete();

        $token = $user
            ->createToken('wallet-api')
            ->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'data' => [
                'user' => $user,
                'token' => $token,
                'token_type' => 'Bearer',
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'user' => $request->user(),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()
            ->currentAccessToken()
            ?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }
}