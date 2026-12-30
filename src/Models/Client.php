<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An app that registered itself (RFC 7591). It has no secret: PKCE protects its sign-ins.
 *
 * @property string $client_id
 * @property string $name
 * @property list<string> $redirect_uris
 * @property Carbon|null $last_used_at
 */
final class Client extends Model
{
    protected $table = 'sunrice_mcp_oauth_clients';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['redirect_uris' => 'array', 'last_used_at' => 'datetime'];
    }

    /** One of its own addresses; on this computer the port may differ (RFC 8252). */
    public function allows(string $uri): bool
    {
        return in_array($uri, $this->redirect_uris, true)
            || (self::local($uri) && in_array(self::portless($uri), array_map(self::portless(...), array_filter($this->redirect_uris, self::local(...))), true));
    }

    public static function acceptable(mixed $uri): bool
    {
        if (! is_string($uri) || strlen($uri) > 1000 || preg_match('/[^\x21-\x7e]|[\\\\#]/', $uri)) {
            return false;
        }
        $parts = parse_url($uri);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return self::local($uri) || (($parts['scheme'] ?? '') === 'https' && ! isset($parts['port']) && in_array($parts['host'] ?? '', (array) config('mcp-oauth.redirect_hosts'), true));
    }

    private static function local(string $uri): bool
    {
        $parts = parse_url($uri);

        return is_array($parts) && ($parts['scheme'] ?? '') === 'http' && in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true) && ! isset($parts['user']);
    }

    private static function portless(string $uri): string
    {
        return (string) preg_replace('~^(http://(?:localhost|127\.0\.0\.1|\[::1\])):\d+~', '$1', $uri);
    }
}
