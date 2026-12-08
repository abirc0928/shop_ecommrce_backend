<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\ApiResponseHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Services\AuthService;

class AuthController extends Controller
{
    //
    public function login(LoginRequest $request, AuthService $authService)
    {
        $result = $authService->login($request->validated());

        $user = $result['user'];
        $user->token = $result['token'];
        $user->account_type = $result['account_type'];

        return ApiResponseHelper::success(
            UserResource::make($user),
            'Login successful',
            200
        );
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponseHelper::success([], 'Logged out successfully');
    }

    public function register(RegisterRequest $request, AuthService $authService)
    {
        $result = $authService->register($request->validated());

        $user = $result['user'];
        $user->token = $result['token'];
        $user->account_type = $result['account_type'];

        return ApiResponseHelper::success(
            UserResource::make($user),
            'Registration successful',
            201
        );
    }

    // public function userIndex(Request $request)
    // {
    //     if ($request->user()->tokenCan('guest-user')) {
    //         $currentToken = $request->user()->currentAccessToken();
    //         $request->user()->tokens()->whereNotIn('token', [$currentToken->token])->delete();
    //         return ApiResponseHelper::error([], 'Unauthorized', 403);
    //     }
    //     return UserResource::make($request->user());
    // }

}
