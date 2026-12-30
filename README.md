# Sunrice MCP OAuth

Sign-in for the MCP servers of a [Sunrice Admin](https://packagist.org/packages/sunrice/admin) app. People add the server's address in Claude, Codex, Antigravity or ChatGPT, sign in to the admin panel and press Approve. No tokens to copy.

It issues Sunrice's own AI access tokens, so permissions, the activity log, "Sign out everywhere" and revoking (AI access in the panel) work as they do for tokens made by hand. A token from a sign-in works at the one MCP server the user approved.

## Install

```json
"repositories": [{ "type": "vcs", "url": "https://github.com/Digital-Citra-Kreatif/sunrice-mcp-oauth" }]
```

```bash
composer require sunrice/mcp-oauth
php artisan migrate
```

Add the plugin to the panel:

```php
$panel->plugin(\Sunrice\McpOAuth\McpOAuthPlugin::make());
```

That covers Sunrice's own server at `/mcp`. For an MCP server of the app, publish the config (`php artisan vendor:publish --tag=mcp-oauth-config`) and list it. Its route needs Sunrice's `AuthenticateAiToken` middleware.

```php
'resources' => [
    'mcp/marketing' => [
        'name' => 'Marketing tools',
        'ability' => 'marketing.assist',
        'can' => ['Read prospects', 'Propose changes for your review'],
    ],
],
```

The user needs the permissions to open the panel and to connect AI agents, and the resource's `ability` if it has one.

The consent page offers "Read only". Sunrice gives such a token only the tools marked `#[IsReadOnly]`, and refuses it any ability that doesn't end in `.view`. If the server's tools or `ability` don't follow that, set `'read_only' => false` to leave the choice out.

### Web server

`/.well-known/oauth-protected-resource`, everything under it, and `/.well-known/oauth-authorization-server` must reach Laravel. RunCloud's nginx blocks them by default.

## Connect

```bash
claude mcp add --transport http NAME https://app.example/mcp && claude mcp login NAME
codex mcp add NAME --url https://app.example/mcp && codex mcp login NAME
agy mcp add NAME https://app.example/mcp   # then /mcp in agy, Authenticate
```

In claude.ai and ChatGPT, add a custom connector with the same address and choose OAuth.

## Limits

- Clients register themselves (DCR) and use PKCE; there are no client secrets and no client ID metadata documents.
- No refresh tokens: after `token_days` (90) the client asks to sign in again.
- A sign-in returns only to localhost or a host in `redirect_hosts`. Add a host there for another web client.
