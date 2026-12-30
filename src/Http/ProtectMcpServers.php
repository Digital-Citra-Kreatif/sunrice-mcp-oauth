<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth\Http;

use Closure;
use Illuminate\Http\Request;
use Sunrice\Admin\Ai\AiToken;
use Sunrice\McpOAuth\McpResource;
use Sunrice\McpOAuth\Models\Grant;
use Symfony\Component\HttpFoundation\Response;

/** A token from a sign-in works only at the MCP server the user approved: on every request, so no other route takes it for a general one. */
final class ProtectMcpServers
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->strays($request)) {
            return $next($request);
        }
        $url = McpResource::at($request->path())?->metadataUrl();

        return response()->json(['error' => 'This access token is for another MCP server.'], 401)
            ->header('WWW-Authenticate', $url === null ? 'Bearer error="invalid_token"' : 'Bearer error="invalid_token", resource_metadata="'.$url.'"');
    }

    private function strays(Request $request): bool
    {
        $plain = (string) $request->bearerToken();
        $token = str_starts_with($plain, AiToken::PREFIX) ? AiToken::findValid($plain) : null;
        $grant = $token === null ? null : Grant::query()->where('token_id', $token->id)->first();
        // Signing in again with an old token still set is fine.
        if ($grant === null || $request->is('.well-known/*', 'oauth/*')) {
            return false;
        }

        // Sunrice's server takes files at "/upload" under its own path.
        return ! in_array(trim($request->path(), '/'), [$grant->resource, $grant->resource.'/upload'], true);
    }
}
