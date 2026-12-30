<?php

declare(strict_types=1);

namespace Sunrice\McpOAuth\Http;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Sunrice\Admin\Users\Impersonation;
use Sunrice\McpOAuth\McpResource;
use Sunrice\McpOAuth\Models\Client;
use Sunrice\McpOAuth\Models\Code;
use Symfony\Component\HttpFoundation\Response as AnyResponse;

/** What the user sees: who asks for access to what, and Approve or Deny. */
final class ConsentController
{
    public function show(Request $request): AnyResponse
    {
        // Straight from the panel's sign-in page, which follows redirects with Inertia: this isn't an Inertia page.
        if ($request->header('X-Inertia') !== null) {
            return Inertia::location($request->fullUrl());
        }
        $asked = $this->asked($request);
        if ($asked instanceof AnyResponse) {
            return $asked;
        }
        [$client, $resource, $redirectUri] = $asked;

        return $this->page('consent', [
            'client' => $client,
            'resource' => $resource,
            'user' => $request->user(),
            'returnsTo' => parse_url($redirectUri, PHP_URL_HOST),
            'refusal' => $resource->refusal($request->user()),
            'days' => max(1, (int) config('mcp-oauth.token_days')),
            'fields' => array_filter($request->only(['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'state', 'resource']), is_string(...)),
        ]);
    }

    public function decide(Request $request): AnyResponse
    {
        $asked = $this->asked($request);
        if ($asked instanceof AnyResponse) {
            return $asked;
        }
        [$client, $resource, $redirectUri] = $asked;
        $user = $request->user();
        if ($request->input('decision') !== 'approve' || ! $user instanceof Authenticatable || $resource->refusal($user) !== null) {
            return $this->back($request, $redirectUri, ['error' => 'access_denied']);
        }

        return $this->back($request, $redirectUri, ['code' => Code::issue([
            'client_id' => $client->client_id,
            'user_id' => (string) $user->getAuthIdentifier(),
            'redirect_uri' => $redirectUri,
            'code_challenge' => $request->string('code_challenge')->toString(),
            'resource' => $resource->path,
            'read_only' => $resource->readOnly && $request->boolean('read_only'),
        ])]);
    }

    /** @return array{0: Client, 1: McpResource, 2: string}|AnyResponse what is asked for, or the answer when that isn't valid */
    private function asked(Request $request): array|AnyResponse
    {
        // The access would outlast the impersonation.
        if (app(Impersonation::class)->active()) {
            return $this->page('error', ['message' => 'Return to your own account first, then connect again.'], 403);
        }
        $redirectUri = $request->input('redirect_uri');
        $clientId = $request->input('client_id');
        $client = is_string($clientId) ? Client::query()->where('client_id', $clientId)->first() : null;
        // Never sent back to an address that isn't the client's own.
        if ($client === null || ! is_string($redirectUri) || ! Client::acceptable($redirectUri) || ! $client->allows($redirectUri)) {
            return $this->page('error', ['message' => 'This sign-in link is not valid any more. Start again from your AI app; if it keeps failing, remove the server there and add it again.'], 400);
        }
        if ($request->input('response_type') !== 'code') {
            return $this->back($request, $redirectUri, ['error' => 'unsupported_response_type']);
        }
        $challenge = $request->input('code_challenge');
        if ($request->input('code_challenge_method') !== 'S256' || ! is_string($challenge) || preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge) !== 1) {
            return $this->back($request, $redirectUri, ['error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required.']);
        }
        $resource = McpResource::requested($request->input('resource'));

        return $resource === null
            ? $this->back($request, $redirectUri, ['error' => 'invalid_target', 'error_description' => 'Unknown MCP server address.'])
            : [$client, $resource, $redirectUri];
    }

    /** @param  array<string, string>  $answer */
    private function back(Request $request, string $redirectUri, array $answer): RedirectResponse
    {
        $state = $request->input('state');
        $answer += (is_string($state) ? ['state' => $state] : []) + ['iss' => url('/')];

        return redirect()->away($redirectUri.(str_contains($redirectUri, '?') ? '&' : '?').http_build_query($answer));
    }

    /** @param  array<string, mixed>  $data */
    private function page(string $view, array $data, int $status = 200): Response
    {
        $nonce = Str::random(24);

        // No form-action: browsers apply it to the redirects after Approve too, which lead to the client.
        return response()->view("mcp-oauth::{$view}", $data + ['nonce' => $nonce], $status)
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'nonce-{$nonce}'; base-uri 'none'; frame-ancestors 'none'")
            ->header('Cache-Control', 'no-store');
    }
}
