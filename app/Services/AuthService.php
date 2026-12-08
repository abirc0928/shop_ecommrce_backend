<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Auth\AuthenticationException;

class AuthService
{
    public function login(array $credentials)
    {
        $user = User::where('email', $credentials['email'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {

            throw new AuthenticationException('Invalid credentials.');
        }

        // Determine user role
        $isStaff = $user->roles()->exists();

        $ability = $isStaff ? 'admin:access' : 'customer:access';

        // Create Sanctum token
        $token = $user->createToken('auth_token', [$ability])->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'account_type' => $isStaff ? 'admin' : 'customer',
        ];
    }

    public function register(array $data)
    {
        // Create a new user
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
        // Create Sanctum token for the new user
        $token = $user->createToken('auth_token', ['customer:access'])->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'account_type' => 'customer',
        ];
    }
}