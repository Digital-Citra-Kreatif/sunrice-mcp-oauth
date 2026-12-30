<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Security\AccountGuard;

/** An MCP server of the app, as configured in mcp-oauth.resources. */
final readonly class McpResource
{
    /** @param  list<string>  $can */
    private function __construct(public string $path, public string $name, public ?string $ability, public array $can, public bool $readOnly) {}

    /** @return array<string, self> by path */
    public static function all(): array
    {
        $configured = (array) config('mcp-oauth.resources');
        if ($configured === []) {
            $configured = [(string) config('sunrice-admin.ai.path', 'mcp') => []];
        }
        $all = [];
        foreach ($configured as $path => $options) {
            $path = trim((string) $path, '/');
            $all[$path] = new self($path, $options['name'] ?? (string) config('app.name'), $options['ability'] ?? null, $options['can'] ?? ['Use its tools with your account\'s permissions'], $options['read_only'] ?? true);
        }

        return $all;
    }

    public static function at(string $path): ?self
    {
        return self::all()[trim($path, '/')] ?? null;
    }

    /** The one a client asked for by its address; without one, the only one there is. */
    public static function requested(mixed $url): ?self
    {
        $all = self::all();
        if ($url === null || $url === '') {
            return count($all) === 1 ? reset($all) : null;
        }
        foreach ($all as $resource) {
            if (is_string($url) && rtrim($url, '/') === $resource->url()) {
                return $resource;
            }
        }

        return null;
    }

    public function url(): string
    {
        return url($this->path);
    }

    public function metadataUrl(): string
    {
        return url('.well-known/oauth-protected-resource/'.$this->path);
    }

    /** Why this user can't connect an agent to it, if so. */
    public function refusal(?Authenticatable $user): ?string
    {
        return match (true) {
            ! $user instanceof Authorizable || ! $user->can(Panel::ACCESS) => 'Your account may not open the admin panel.',
            ! $user->can('sunrice.ai.connect') => 'Your account may not connect AI agents. An administrator can allow it under Roles.',
            app(AccountGuard::class)->isLocked($user) => 'Your account is locked.',
            $this->ability !== null && ! $user->can($this->ability) => "Your account may not use {$this->name}. An administrator can allow it under Roles.",
            default => null,
        };
    }
}
