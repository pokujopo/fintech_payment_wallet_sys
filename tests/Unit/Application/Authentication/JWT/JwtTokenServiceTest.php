<?php

namespace Tests\Unit\Application\Authentication\JWT;

use App\Application\Authentication\JWT\Contracts\TokenService;
use Tests\TestCase;

final class JwtTokenServiceTest extends TestCase
{
    public function test_it_issues_and_verifies_an_access_token(): void
    {
        $service = app(TokenService::class);

        $token = $service->issue(123);

        $this->assertIsString($token);
        $this->assertNotEmpty($token);

        $claims = $service->verify($token);

        $this->assertSame('123', $claims['sub']);
        $this->assertSame('fintech-api', $claims['iss']);
        $this->assertSame('user-api', $claims['aud']);
        $this->assertArrayHasKey('iat', $claims);
        $this->assertArrayHasKey('nbf', $claims);
        $this->assertArrayHasKey('exp', $claims);
        $this->assertArrayHasKey('jti', $claims);

        $this->assertSame(
            600,
            $claims['exp'] - $claims['iat'],
        );
    }

    public function test_it_rejects_a_tampered_token(): void
    {
        $service = app(TokenService::class);

        $token = $service->issue(123);

        $parts = explode('.', $token);

        $parts[1] = rtrim(
            strtr(
                base64_encode(
                    json_encode([
                        'iss' => 'fintech-api',
                        'aud' => 'user-api',
                        'sub' => '999',
                        'iat' => time(),
                        'nbf' => time(),
                        'exp' => time() + 600,
                        'jti' => 'tampered',
                    ])
                ),
                '+/',
                '-_'
            ),
            '='
        );

        $tamperedToken = implode('.', $parts);

        $this->expectException(\RuntimeException::class);

        $service->verify($tamperedToken);
    }
}