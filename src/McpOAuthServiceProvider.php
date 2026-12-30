<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Sunrice\McpOAuth\Http\OAuthController;
use Sunrice\McpOAuth\Http\ProtectMcpServers;
use Sunrice\McpOAuth\Models\Client;
use Sunrice\McpOAuth\Models\Code;

final class McpOAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/mcp-oauth.php', 'mcp-oauth');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'mcp-oauth');
        $this->publishes([__DIR__.'/../config/mcp-oauth.php' => config_path('mcp-oauth.php')], 'mcp-oauth-config');

        // Also with AI access off: a limited token must never pass as a general one.
        $this->app->make(Kernel::class)->pushMiddleware(ProtectMcpServers::class);
        if (config('sunrice-admin.ai.enabled', true) === false) {
            return;
        }

        // A refused MCP request says where to sign in, which is what makes clients offer it.
        AddWwwAuthenticateHeader::resolveResourceMetadataUrlUsing(fn (Request $request): ?string => McpResource::at($request->path())?->metadataUrl());

        // No session, cookies or CSRF: clients call these, not people.
        if (! $this->app->routesAreCached()) {
            Route::get('.well-known/oauth-protected-resource/{path?}', [OAuthController::class, 'resource'])->where('path', '.*');
            Route::get('.well-known/oauth-authorization-server', [OAuthController::class, 'server']);
            Route::middleware('throttle:30,1')->group(function (): void {
                Route::post('oauth/register', [OAuthController::class, 'register'])->name('mcp-oauth.register');
                Route::post('oauth/token', [OAuthController::class, 'token'])->name('mcp-oauth.token');
            });
        }

        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->call(self::prune(...))->daily()->name('mcp-oauth:prune'));
    }

    /** Expired codes, and clients that registered but never finished signing in. */
    public static function prune(): void
    {
        Code::query()->where('expires_at', '<', now())->delete();
        Client::query()->whereNull('last_used_at')->where('created_at', '<', now()->subWeek())->delete();
    }
}
