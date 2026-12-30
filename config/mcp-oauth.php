<?php

return [
    /*
     * The MCP servers people can connect to, by path. Empty: Sunrice's own server (sunrice-admin.ai.path).
     *
     *     'mcp/marketing' => [
     *         'name' => 'Marketing tools',                // on the consent page
     *         'ability' => 'marketing.assist',            // what the user must be allowed, besides connecting AI agents
     *         'can' => ['Read prospects', 'Propose changes for your review'],
     *         'read_only' => false,                       // no "Read only" choice: such a token gets only tools marked
     *                                                     // #[IsReadOnly], and is refused abilities not ending in ".view"
     *     ],
     */
    'resources' => [],

    /*
     * Where a sign-in may return to: these hosts over https, and this computer (localhost, any port).
     * Anyone can register a client, so this list is what stops a look-alike from receiving a token.
     */
    'redirect_hosts' => [
        'claude.ai',
        'claude.com',
        'chatgpt.com',
        'antigravity.google',
        'antigravity.google.com',
        'www.cursor.com',
    ],

    // After this many days the client asks the user to sign in again.
    'token_days' => (int) env('MCP_OAUTH_TOKEN_DAYS', 90),
];
