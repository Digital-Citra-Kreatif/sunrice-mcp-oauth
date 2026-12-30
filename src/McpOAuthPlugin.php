<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth;

use Illuminate\Support\Facades\Route;
use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Panel;
use Sunrice\McpOAuth\Http\ConsentController;

/**
 * The consent page, inside the panel so its sign-in, two-factor and account rules apply:
 *
 *     $panel->plugin(McpOAuthPlugin::make());
 */
final class McpOAuthPlugin extends BasePlugin
{
    public function id(): string
    {
        return 'mcp-oauth';
    }

    public function register(Panel $panel): void
    {
        $panel->routes(function (): void {
            Route::get('oauth/authorize', [ConsentController::class, 'show'])->name('mcp-oauth.authorize');
            Route::post('oauth/authorize', [ConsentController::class, 'decide'])->name('mcp-oauth.decide');
        });
    }
}
