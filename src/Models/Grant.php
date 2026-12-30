<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The one MCP server a token works at.
 *
 * @property int $token_id
 * @property string $client_id
 * @property string $resource
 */
final class Grant extends Model
{
    protected $table = 'sunrice_mcp_oauth_grants';

    protected $guarded = [];
}
