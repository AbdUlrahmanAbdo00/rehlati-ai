<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * Returns Authorization header with a real JWT token for the given user.
     * Creates a regular User if none provided.
     */
    protected function jwtHeaders(?User $user = null): array
    {
        $user ??= User::factory()->create();
        $token = auth('api')->login($user);

        return ['Authorization' => 'Bearer ' . $token];
    }

    /**
     * Returns Authorization header with a JWT token for an admin user.
     */
    protected function adminJwtHeaders(?User $user = null): array
    {
        $user ??= User::factory()->admin()->create();

        return $this->jwtHeaders($user);
    }
}
