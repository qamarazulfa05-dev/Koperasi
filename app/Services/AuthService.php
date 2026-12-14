<?php

namespace App\Services;

use App\Exceptions\AuthenticationFailedException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

final class AuthService
{
    /**
     * @param  array{email: string, password: string, device_name?: string|null}  $credentials
     * @return array{user: User, token: string, token_type: string}
     */
    public function login(array $credentials): array
    {
        $user = User::query()->where('email', $credentials['email'])->first();

        if ($user === null || ! Hash::check($credentials['password'], $user->password)) {
            throw new AuthenticationFailedException;
        }

        $deviceName = $credentials['device_name'] ?? 'koperasi-api';

        return [
            'user' => $user,
            'token' => $user->createToken($deviceName, ['*'])->plainTextToken,
            'token_type' => 'Bearer',
        ];
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()?->delete();
    }
}
