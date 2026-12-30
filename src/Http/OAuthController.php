<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth\Http;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Sunrice\Admin\Actions\Ai\CreateAiToken;
use Sunrice\Admin\Panel;
use Sunrice\McpOAuth\McpResource;
use Sunrice\McpOAuth\Models\Client;
use Sunrice\McpOAuth\Models\Code;
use Sunrice\McpOAuth\Models\Grant;

/** What clients call: discovery, registration, and trading an approval for a token. */
final class OAuthController
{
    public const SCOPE = 'mcp:use';

    public function resource(string $path = ''): JsonResponse
    {
        $resource = $path === '' ? McpResource::requested(null) : McpResource::at($path);
        abort_if($resource === null, 404);

        // Clients compare "resource" with the address they were given, character for character.
        return response()->json([
            'resource' => $resource->url(),
            'resource_name' => $resource->name,
            'authorization_servers' => [url('/')],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => [self::SCOPE],
        ]);
    }

    public function server(): JsonResponse
    {
        return response()->json([
            'issuer' => url('/'),
            'authorization_endpoint' => route('sunrice.admin.mcp-oauth.authorize'),
            'token_endpoint' => route('mcp-oauth.token'),
            'registration_endpoint' => route('mcp-oauth.register'),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'authorization_response_iss_parameter_supported' => true,
            'scopes_supported' => [self::SCOPE],
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $uris = $request->input('redirect_uris');
        if (! is_array($uris) || $uris === [] || count($uris) > 10) {
            return $this->error('invalid_redirect_uri', 'Send 1 to 10 redirect_uris.');
        }
        // Some editors send several addresses at once (localhost and their own scheme): the ones allowed here are kept.
        $uris = array_values(array_unique(array_filter($uris, Client::acceptable(...))));
        if ($uris === []) {
            return $this->error('invalid_redirect_uri', 'No redirect_uri is allowed here. The app\'s owner can add a host to mcp-oauth.redirect_hosts.');
        }
        $name = $request->input('client_name');
        $name = is_string($name) ? Str::limit(trim((string) preg_replace('/[^\p{L}\p{N} ._()\-]+/u', ' ', $name)), 80, '') : '';

        $client = Client::query()->create([
            'client_id' => 'mcp_'.Str::random(40),
            'name' => $name === '' ? 'MCP client' : $name,
            'redirect_uris' => $uris,
        ]);

        return response()->json([
            'client_id' => $client->client_id,
            'client_id_issued_at' => now()->getTimestamp(),
            'client_name' => $client->name,
            'redirect_uris' => $client->redirect_uris,
            'grant_types' => ['authorization_code'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
            'scope' => self::SCOPE,
        ], 201)->header('Cache-Control', 'no-store');
    }

    public function token(Request $request, Panel $panel, CreateAiToken $tokens): JsonResponse
    {
        if ($request->input('grant_type') !== 'authorization_code') {
            return $this->error('unsupported_grant_type', 'Only authorization_code is supported.');
        }
        foreach (['client_id', 'code', 'redirect_uri', 'code_verifier'] as $field) {
            if (is_array($request->input($field))) {
                return $this->error('invalid_request', "Send {$field} once.");
            }
        }
        $client = Client::query()->where('client_id', $request->string('client_id')->toString())->first();
        if ($client === null) {
            return $this->error('invalid_client', 'Unknown client_id. Register again.', 401);
        }

        $code = Code::findValid($request->string('code')->toString());
        $resource = $code === null ? null : McpResource::at($code->resource);
        if ($code === null || $resource === null
            || $code->client_id !== $client->client_id
            || $code->redirect_uri !== $request->string('redirect_uri')->toString()
            || ! $code->provenBy($request->string('code_verifier')->toString())
            || ($request->filled('resource') && McpResource::requested($request->input('resource'))?->path !== $resource->path)
            || ! $code->consume()) {
            return $this->error('invalid_grant', 'The code is wrong, expired or already used.');
        }

        // What they may do can have changed since they approved.
        $user = $panel->getUserModel()::query()->whereKey($code->user_id)->first();
        if (! $user instanceof Authenticatable || $resource->refusal($user) !== null) {
            return $this->error('invalid_grant', 'This user may not connect to this server.');
        }

        $days = max(1, (int) config('mcp-oauth.token_days'));
        $plain = DB::transaction(function () use ($tokens, $user, $client, $code, $resource, $days): string {
            [$token, $plain] = $tokens->handle($user, "{$client->name} (OAuth, {$resource->path})", $code->read_only, now()->addDays($days));
            Grant::query()->create(['token_id' => $token->id, 'client_id' => $client->client_id, 'resource' => $resource->path]);
            $client->update(['last_used_at' => now()]);

            return $plain;
        });

        return response()->json([
            'access_token' => $plain,
            'token_type' => 'Bearer',
            'expires_in' => $days * 86400,
            'scope' => self::SCOPE,
        ])->header('Cache-Control', 'no-store');
    }

    private function error(string $error, string $description, int $status = 400): JsonResponse
    {
        return response()->json(['error' => $error, 'error_description' => $description], $status)->header('Cache-Control', 'no-store');
    }
}
