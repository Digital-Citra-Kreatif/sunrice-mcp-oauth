<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Sunrice\Admin\Actions\Ai\RevokeAiTokens;
use Sunrice\Admin\Ai\AiToken;
use Sunrice\Admin\Security\AccountGuard;
use Sunrice\McpOAuth\McpOAuthServiceProvider;
use Sunrice\McpOAuth\Models\Client;
use Sunrice\McpOAuth\Models\Code;
use Sunrice\McpOAuth\Models\Grant;
use Sunrice\McpOAuth\Tests\User;

const VERIFIER = 'a-verifier-of-at-least-forty-three-characters-0123456789';

beforeEach(function () {
    Gate::define('shop.assist', fn (User $user) => $user->name !== 'No shop');
    foreach (['sunrice.access', 'sunrice.ai.connect'] as $name) {
        Permission::findOrCreate($name, 'web');
    }
});

function person(string $name = 'Ana', array $permissions = ['sunrice.access', 'sunrice.ai.connect']): User
{
    $user = User::query()->create(['name' => $name, 'email' => uniqid().'@example.test', 'password' => bcrypt('secret')]);
    $user->givePermissionTo($permissions);

    return $user;
}

function client(string ...$uris): string
{
    return test()->postJson('/oauth/register', ['client_name' => 'Claude Code', 'redirect_uris' => $uris ?: ['http://localhost:4000/callback']])->assertCreated()->json('client_id');
}

function ask(string $client, array $change = []): array
{
    return array_filter(array_replace([
        'client_id' => $client, 'redirect_uri' => 'http://localhost:4000/callback', 'response_type' => 'code', 'state' => 's1',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', VERIFIER, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'resource' => url('mcp/shop'),
    ], $change), fn ($value) => $value !== null);
}

/** @return array<string, string> */
function answer(TestResponse $response): array
{
    parse_str((string) parse_url($response->assertRedirect()->headers->get('Location'), PHP_URL_QUERY), $query);

    return $query;
}

function approve(User $user, array $ask, array $more = []): array
{
    return answer(test()->actingAs($user)->post('/admin/oauth/authorize', $ask + ['decision' => 'approve'] + $more));
}

function trade(array $ask, string $code, array $change = []): TestResponse
{
    auth()->forgetGuards();

    return test()->post('/oauth/token', array_replace(['grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => VERIFIER, 'client_id' => $ask['client_id'], 'redirect_uri' => $ask['redirect_uri'], 'resource' => url('mcp/shop')], $change));
}

function rpc(string $path, ?string $token): TestResponse
{
    auth()->forgetGuards();

    return test()->withHeaders($token === null ? [] : ['Authorization' => "Bearer {$token}"])->postJson($path, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']]]);
}

it('tells a client without a token where to sign in', function () {
    $header = rpc('/mcp/shop', null)->assertUnauthorized()->headers->get('WWW-Authenticate');
    expect($header)->toContain('resource_metadata="'.url('.well-known/oauth-protected-resource/mcp/shop').'"');
    $this->getJson('/.well-known/oauth-protected-resource/mcp/shop')->assertOk()->assertJson(['resource' => url('mcp/shop'), 'authorization_servers' => [url('/')]]);
    $this->getJson('/.well-known/oauth-protected-resource/mcp/other')->assertNotFound();
    $this->getJson('/.well-known/oauth-authorization-server')->assertOk()->assertJson(['issuer' => url('/'), 'authorization_endpoint' => url('admin/oauth/authorize'), 'code_challenge_methods_supported' => ['S256']]);
});

it('signs in, and the token works only at the server that was approved', function () {
    $user = person();
    $ask = ask(client());
    $this->get('/admin/oauth/authorize?'.http_build_query($ask))->assertRedirect(url('admin/login'));
    $this->actingAs($user)->get('/admin/oauth/authorize?'.http_build_query($ask))->assertOk()->assertSee('Connect Claude Code to Shop tools?')->assertSee('Read orders')->assertSee('an app on this computer');

    $answer = approve($user, $ask);
    expect($answer)->toMatchArray(['state' => 's1', 'iss' => url('/')]);
    $token = trade($ask, $answer['code'])->assertOk()->assertJson(['token_type' => 'Bearer', 'expires_in' => 90 * 86400])->json('access_token');

    rpc('/mcp/shop', $token)->assertOk()->assertJsonPath('result.serverInfo.name', fn ($name) => is_string($name));
    rpc('/mcp', $token)->assertUnauthorized()->assertJson(['error' => 'This access token is for another MCP server.']);
    $this->withToken($token)->postJson('/mcp/upload')->assertUnauthorized();
    trade($ask, $answer['code'])->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
});

it('leaves tokens made by hand alone', function () {
    [, $plain] = AiToken::issue((string) person()->id, 'By hand');
    rpc('/mcp', $plain)->assertOk();
    rpc('/mcp/shop', $plain)->assertOk();
});

it('ends the access when the token is revoked', function () {
    $user = person();
    $ask = ask(client());
    $token = trade($ask, approve($user, $ask)['code'])->json('access_token');
    app(RevokeAiTokens::class)->all($user);
    rpc('/mcp/shop', $token)->assertUnauthorized();
    expect(Grant::query()->count())->toBe(0);
});

it('makes a read-only token when asked', function () {
    $user = person();
    $ask = ask(client());
    trade($ask, approve($user, $ask, ['read_only' => '1'])['code'])->assertOk();
    expect(AiToken::query()->sole()->read_only)->toBeTrue();
});

it('leaves the read-only choice out where it would not work', function () {
    config(['mcp-oauth.resources.mcp/shop.read_only' => false]);
    $user = person();
    $ask = ask(client());
    $this->actingAs($user)->get('/admin/oauth/authorize?'.http_build_query($ask))->assertOk()->assertDontSee('Read only');
    trade($ask, approve($user, $ask, ['read_only' => '1'])['code'])->assertOk();
    expect(AiToken::query()->sole()->read_only)->toBeFalse();
});

it('refuses a code with anything different', function (array $change) {
    $ask = ask(client());
    $code = approve(person(), $ask)['code'];
    trade($ask, $code, $change)->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
    expect(AiToken::query()->count())->toBe(0);
})->with([
    'verifier' => [['code_verifier' => str_repeat('b', 50)]],
    'redirect' => [['redirect_uri' => 'http://localhost:4001/callback']],
    'server' => [['resource' => 'http://localhost/mcp']],
    'code' => [['code' => 'nope']],
]);

it('refuses another client, an old code, and a user who lost access', function () {
    $user = person();
    $ask = ask(client());
    trade($ask, approve($user, $ask)['code'], ['client_id' => client()])->assertStatus(400);
    trade($ask, 'x', ['client_id' => 'mcp_unknown'])->assertStatus(401);

    $code = approve($user, $ask)['code'];
    $this->travel(6)->minutes();
    trade($ask, $code)->assertStatus(400);

    $code = approve($user, $ask)['code'];
    app(AccountGuard::class)->lock($user);
    trade($ask, $code)->assertStatus(400);
    expect(AiToken::query()->count())->toBe(0);
});

it('does not connect people who may not', function (string $name, array $permissions) {
    $user = person($name, $permissions);
    $ask = ask(client());
    $this->actingAs($user)->get('/admin/oauth/authorize?'.http_build_query($ask))->assertOk()->assertSee('may not')->assertDontSee('value="approve"', false);
    expect(approve($user, $ask)['error'])->toBe('access_denied');
})->with([['No shop', ['sunrice.access', 'sunrice.ai.connect']], ['Ana', ['sunrice.access']]]);

it('returns a denial, and mistakes in the request, to the client', function () {
    $user = person();
    $id = client();
    expect(answer($this->actingAs($user)->post('/admin/oauth/authorize', ask($id) + ['decision' => 'deny']))['error'])->toBe('access_denied')
        ->and(approve($user, ask($id, ['code_challenge_method' => 'plain']))['error'])->toBe('invalid_request')
        ->and(approve($user, ask($id, ['resource' => 'https://other.test/mcp']))['error'])->toBe('invalid_target')
        ->and(approve($user, ask($id, ['resource' => null]))['error'])->toBe('invalid_target')
        ->and(Code::query()->count())->toBe(0);
});

it('never redirects to an address the client did not register', function (string $uri) {
    $this->actingAs(person())->get('/admin/oauth/authorize?'.http_build_query(ask(client(), ['redirect_uri' => $uri])))->assertStatus(400)->assertSee('Cannot connect');
})->with(['https://claude.ai/api/mcp/auth_callback', 'http://localhost:4000/other', 'http://127.0.0.1:4000/callback', 'http://localhost:4000@evil.test/callback', 'http://localhost.evil.test/callback']);

it('accepts another local port, as Claude Code and Codex use', function () {
    $user = person();
    $ask = ask(client('http://127.0.0.1:1455/callback/abc'), ['redirect_uri' => 'http://127.0.0.1:50999/callback/abc']);
    trade($ask, approve($user, $ask)['code'])->assertOk();
});

it('registers the known clients and refuses others', function (string $uri, bool $ok) {
    $this->postJson('/oauth/register', ['client_name' => 'X', 'redirect_uris' => [$uri]])->assertStatus($ok ? 201 : 400);
})->with([
    ['https://claude.ai/api/mcp/auth_callback', true],
    ['https://chatgpt.com/connector_platform_oauth_redirect', true],
    ['https://antigravity.google/oauth-callback', true],
    ['https://antigravity.google.com/oauth/callback', true],
    ['http://127.0.0.1:1455/callback/abc', true],
    ['http://[::1]:1455/callback', true],
    ['https://evil.test/callback', false],
    ['https://claude.ai.evil.test/callback', false],
    ['https://claude.ai:444/callback', false],
    ['https://claude.ai@evil.test/callback', false],
    ['https://evil.test\\@claude.ai/callback', false],
    ['http://claude.ai/callback', false],
    ['javascript:alert(1)', false],
    ['https://claude.ai/callback#x', false],
]);

it('keeps only the allowed addresses of a client that sends several', function () {
    $this->postJson('/oauth/register', ['client_name' => 'Cursor', 'redirect_uris' => ['cursor://anysphere.cursor-mcp/oauth/callback', 'http://localhost:8787/callback', ['x']]])
        ->assertCreated()->assertJson(['redirect_uris' => ['http://localhost:8787/callback']]);
});

it('answers a parameter sent as a list with a plain refusal', function () {
    $id = client();
    foreach (['client_id', 'code', 'redirect_uri', 'code_verifier'] as $field) {
        trade(ask($id), 'x', [$field => ['x']])->assertStatus(400)->assertJson(['error' => 'invalid_request']);
    }
    $this->actingAs(person())->get('/admin/oauth/authorize?'.http_build_query(ask($id, ['client_id' => ['x']])))->assertStatus(400);
    $this->get('/admin/oauth/authorize?'.http_build_query(ask($id, ['code_challenge' => ['x']])))->assertRedirectContains('error=invalid_request');
});

it('gives a limited token no way around its server', function (string $path) {
    $user = person();
    $ask = ask(client());
    $token = trade($ask, approve($user, $ask)['code'])->json('access_token');
    expect(rpc($path, $token)->getStatusCode())->toBeIn([401, 404, 405]);
})->with(['/mcp', '/mcp/', '//mcp', '/MCP', '/%6dcp', '/mcp/upload', '/index.php/mcp', '/mcp/shop/../']);

it('sends an Inertia visit from the sign-in page to a full page load', function () {
    $this->actingAs(person())->get('/admin/oauth/authorize?'.http_build_query(ask(client())), ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location');
});

it('cleans up what was never finished', function () {
    $used = Client::query()->where('client_id', client())->sole();
    $used->update(['last_used_at' => now()]);
    client();
    $this->travel(8)->days();
    McpOAuthServiceProvider::prune();
    expect(Client::query()->sole()->id)->toBe($used->id);
});
