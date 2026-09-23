<?php

namespace App\Http\Controllers\Api\Auth;

use App\Application\Authentication\Contracts\AuthenticationService;
use App\Application\Authentication\Contracts\RegistrationService;
use App\Application\Authentication\Exceptions\AuthenticationException;
use App\Application\Authentication\Exceptions\InvalidCredentialsException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class AuthController extends Controller
{
    public function __construct(
        private readonly AuthenticationService $authenticationService,
        private readonly RegistrationService $registrationService,
    ) {
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'nullable',
                'email',
                'max:255',
                'unique:users,email',
            ],

            'phone_number' => [
                'required',
                'string',
                'regex:/^255\d{9}$/',
                'unique:users,phone_number',
            ],

            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
            ],
        ]);

       $result = $this->registrationService->register(
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'Registration successful.',
            'data' => [
                'user' => $result['user'],
                'wallet' => $result['wallet'],
                'account' => $result['account'],
                'access_token' => $result['access_token'],
                'refresh_token' => $result['refresh_token'],
                'token_type' => 'Bearer',
                'expires_in' => (int) config(
                    'jwt.access_ttl',
                    600,
                ),
            ],
        ], 201);

        return response()->json([
            'success' => true,
            'message' => 'Registration successful.',
            'data' => [
                'user' => $result['user'],
                'wallet' => $result['wallet'],
                'account' => $result['account'],
                'token' => $result['token'],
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

            'password' => [
                'required',
                'string',
            ],
        ]);

        try {
            $result = $this->authenticationService->login(
                    $validated['phone_number'],
                    $validated['password'],
                );
        } catch (InvalidCredentialsException) {
            throw ValidationException::withMessages([
                'phone_number' => [
                    'The provided credentials are incorrect.',
                ],
            ]);
        } catch (AuthenticationException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 403);
        }

        return response()->json([
                'success' => true,
                'message' => 'Login successful.',
                'data' => [
                    'access_token' => $result['access_token'],
                    'refresh_token' => $result['refresh_token'],
                    'token_type' => 'Bearer',
                    'expires_in' => (int) config('jwt.access_ttl', 600),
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
        $this->authenticationService->logout(
            $request->user(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }
}