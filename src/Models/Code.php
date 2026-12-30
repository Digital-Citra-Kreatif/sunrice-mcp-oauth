<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * What the user approved, until the client trades it for a token: once, within five minutes (Antigravity's users copy it by hand).
 *
 * @property int $id
 * @property string $client_id
 * @property string $user_id
 * @property string $redirect_uri
 * @property string $code_challenge
 * @property string $resource
 * @property bool $read_only
 * @property Carbon $expires_at
 */
final class Code extends Model
{
    protected $table = 'sunrice_mcp_oauth_codes';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['read_only' => 'boolean', 'expires_at' => 'datetime'];
    }

    /** @param  array{client_id: string, user_id: string, redirect_uri: string, code_challenge: string, resource: string, read_only: bool}  $approved */
    public static function issue(array $approved): string
    {
        $plain = Str::random(64);
        self::query()->create($approved + ['code_hash' => hash('sha256', $plain), 'expires_at' => now()->addMinutes(5)]);

        return $plain;
    }

    public static function findValid(string $plain): ?self
    {
        return self::query()->where('code_hash', hash('sha256', $plain))->where('expires_at', '>', now())->first();
    }

    public function provenBy(string $verifier): bool
    {
        return preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) === 1
            && hash_equals($this->code_challenge, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
    }

    /** Whether this request is the one that uses it: of two at once, only one deletes the row. */
    public function consume(): bool
    {
        return self::query()->whereKey($this->id)->delete() === 1;
    }
}
