<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Facades\Mcp;
use Orchestra\Testbench\TestCase as Orchestra;
use Sunrice\Admin\AdminServiceProvider;
use Sunrice\Admin\Ai\PanelServer;
use Sunrice\Admin\Http\Middleware\AuthenticateAiToken;
use Sunrice\McpOAuth\McpOAuthServiceProvider;

class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [AdminServiceProvider::class, McpOAuthServiceProvider::class, TestPanelProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('database.connections.sqlite.foreign_key_constraints', true);
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        $app['config']->set('inertia.testing.ensure_pages_exist', false);
        $app['config']->set('mcp-oauth.resources', ['mcp' => [], 'mcp/shop' => ['name' => 'Shop tools', 'ability' => 'shop.assist', 'can' => ['Read orders']]]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->app->make('migrator')->path(__DIR__.'/migrations');
    }

    protected function defineRoutes($router): void
    {
        Mcp::web('mcp/shop', PanelServer::class)->middleware(AuthenticateAiToken::class);
    }

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app->forgetScopedInstances();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
