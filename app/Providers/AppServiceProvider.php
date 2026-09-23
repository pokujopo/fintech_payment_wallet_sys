<?php

namespace App\Providers;

use App\Core\Shared\Idempotency\Contracts\IdempotencyContract;
use App\Core\Ledger\Contracts\LedgerContract;
use App\Core\Transaction\Contracts\TransactionContract;
use App\Core\Wallet\Contracts\WalletContract;
use App\Core\Ledger\Services\LedgerService;
use App\Core\Transaction\Services\TransactionService;
use App\Core\Wallet\Services\WalletService;
use Illuminate\Support\ServiceProvider;
use App\Core\Shared\Idempotency\Services\IdempotencyService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use App\Application\Authorization\Contracts\CapabilityPolicy;
use App\Application\Authorization\Policies\RoleCapabilityPolicy;
use App\Application\Credentials\Contracts\CredentialService;
use App\Application\Credentials\Services\PasswordCredentialService;
use App\Application\Identity\Contracts\IdentityResolver;
use App\Application\Identity\Services\IdentityResolverService;
use App\Application\Authentication\Contracts\AuthenticationService;
use App\Application\Authentication\Contracts\RegistrationService;
use App\Application\Authentication\Services\AuthenticationService as AuthenticationServiceImpl;
use App\Application\Authentication\Services\RegistrationService as RegistrationServiceImpl;
use App\Application\Authentication\JWT\Contracts\TokenService;
use App\Application\Authentication\JWT\Services\JwtTokenService;
use App\Application\Authentication\JWT\Contracts\RefreshTokenService;
use App\Application\Authentication\JWT\Services\RefreshTokenService as RefreshTokenServiceImpl;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            WalletContract::class,
            WalletService::class
        );
        $this->app->bind(
            IdempotencyContract::class,
            IdempotencyService::class
                );
                
        $this->app->bind(
            RefreshTokenService::class,
            RefreshTokenServiceImpl::class,
        );

        $this->app->bind(
            TokenService::class,
            JwtTokenService::class
                );

        $this->app->bind(
            LedgerContract::class,
            LedgerService::class
        );
        $this->app->bind(
            CredentialService::class,
            PasswordCredentialService::class
        );

        $this->app->bind(
            IdentityResolver::class,
            IdentityResolverService::class,
        );

        $this->app->bind(
            AuthenticationService::class,
            AuthenticationServiceImpl::class,
        );

        $this->app->bind(
            RegistrationService::class,
            RegistrationServiceImpl::class,
        );

        $this->app->bind(
            TransactionContract::class,
            TransactionService::class
        );

        $this->app->bind(
            CapabilityPolicy::class,
            RoleCapabilityPolicy::class
        );
    }

    public function boot(): void
    {
        RateLimiter::for('wallet', function (Request $request) {
    $userId = $request->user()?->id;

    return Limit::perMinute(30)
        ->by(
            $userId
                ? 'user:' . $userId
                : 'ip:' . $request->ip()
        );
});

RateLimiter::for('payments', function (Request $request) {
    return Limit::perMinute(10)
        ->by(
            'user:' . (
                $request->user()?->id
                ?? $request->ip()
            )
        );
});
    }
}