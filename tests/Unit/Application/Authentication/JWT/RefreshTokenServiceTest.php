<?php

namespace Tests\Unit\Application\Authentication\JWT;

use App\Application\Authentication\JWT\Contracts\RefreshTokenService;
use App\Models\RefreshToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RefreshTokenServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_issues_a_refresh_token(): void
    {
        $user = User::factory()->create();

        $service = app(RefreshTokenService::class);

        $result = $service->issue($user->id);

        $this->assertIsString($result['token']);
        $this->assertNotEmpty($result['token']);

        $model = $result['model'];

        $this->assertInstanceOf(
            RefreshToken::class,
            $model,
        );

        $this->assertSame(
            $user->id,
            $model->user_id,
        );

        $this->assertNotSame(
            $result['token'],
            $model->token_hash,
        );

        $this->assertSame(
            hash('sha256', $result['token']),
            $model->token_hash,
        );

        $this->assertNotNull($model->family_id);
        $this->assertTrue($model->expires_at->isFuture());
        $this->assertNull($model->revoked_at);
    }

    public function test_it_validates_a_refresh_token(): void
    {
        $user = User::factory()->create();

        $service = app(RefreshTokenService::class);

        $result = $service->issue($user->id);

        $validated = $service->validate(
            $result['token'],
        );

        $this->assertSame(
            $result['model']->id,
            $validated->id,
        );
    }

    public function test_it_rejects_an_invalid_refresh_token(): void
    {
        $service = app(RefreshTokenService::class);

        $this->expectException(\RuntimeException::class);

        $service->validate(
            'invalid-refresh-token',
        );
    }

    public function test_it_rejects_a_revoked_refresh_token(): void
    {
        $user = User::factory()->create();

        $service = app(RefreshTokenService::class);

        $result = $service->issue($user->id);

        $service->revoke($result['model']);

        $this->expectException(\RuntimeException::class);

        $service->validate(
            $result['token'],
        );
    }

    public function test_it_rejects_an_expired_refresh_token(): void
    {
        $user = User::factory()->create();

        $service = app(RefreshTokenService::class);

        $result = $service->issue($user->id);

        $result['model']->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->expectException(\RuntimeException::class);

        $service->validate(
            $result['token'],
        );
    }

    public function test_it_revokes_a_refresh_token(): void
    {
        $user = User::factory()->create();

        $service = app(RefreshTokenService::class);

        $result = $service->issue($user->id);

        $service->revoke($result['model']);

        $result['model']->refresh();

        $this->assertNotNull(
            $result['model']->revoked_at,
        );
    }

    public function test_it_rotates_a_refresh_token(): void
{
    $user = User::factory()->create();

    $service = app(RefreshTokenService::class);

    $first = $service->issue($user->id);

    $second = $service->rotate(
        $first['model'],
    );

    $first['model']->refresh();

    $this->assertNotSame(
        $first['token'],
        $second['token'],
    );

    $this->assertSame(
        $first['model']->family_id,
        $second['model']->family_id,
    );

    $this->assertSame(
        $user->id,
        $second['model']->user_id,
    );

    $this->assertNotNull(
        $first['model']->revoked_at,
    );

    $this->assertSame(
        $second['model']->id,
        $first['model']->replaced_by,
    );

    $this->assertNotNull(
        $first['model']->last_used_at,
    );

    $this->assertSame(
        $first['model']->token_hash,
        hash('sha256', $first['token']),
    );

    $this->assertSame(
        $second['model']->token_hash,
        hash('sha256', $second['token']),
    );
}

public function test_it_cannot_rotate_a_revoked_refresh_token(): void
{
    $user = User::factory()->create();

    $service = app(RefreshTokenService::class);

    $first = $service->issue($user->id);

    $service->revoke($first['model']);

    $this->expectException(\RuntimeException::class);

    $service->rotate(
        $first['model'],
    );
}

public function test_it_revokes_an_entire_refresh_token_family(): void
{
    $user = User::factory()->create();

    $service = app(RefreshTokenService::class);

    $first = $service->issue($user->id);

    $second = $service->rotate(
        $first['model'],
    );

    $service->revokeFamily(
        $second['model']->family_id,
    );

    $first['model']->refresh();
    $second['model']->refresh();

    $this->assertNotNull(
        $first['model']->revoked_at,
    );

    $this->assertNotNull(
        $second['model']->revoked_at,
    );
}
public function test_reusing_a_rotated_token_revokes_the_entire_family(): void
{
    $user = User::factory()->create();

    $service = app(RefreshTokenService::class);

    $first = $service->issue($user->id);

    $second = $service->rotate(
        $first['model'],
    );

    try {
        $service->validate(
            $first['token'],
        );

        $this->fail(
            'Expected refresh-token replay detection.'
        );
    } catch (\RuntimeException $exception) {
        $this->assertSame(
            'Refresh token replay detected.',
            $exception->getMessage(),
        );
    }

    $second['model']->refresh();

    $this->assertNotNull(
        $second['model']->revoked_at,
    );
}
}