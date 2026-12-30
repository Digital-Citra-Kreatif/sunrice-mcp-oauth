<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth\Tests;

use Sunrice\Admin\Panel;
use Sunrice\Admin\PanelProvider;
use Sunrice\McpOAuth\McpOAuthPlugin;

final class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->path('admin')->plugin(McpOAuthPlugin::make());
    }
}
