<?php

declare(strict_types=1);

use Lapis\Audit\AuditLog;
use Lapis\Auth\Role;
use Lapis\Mcp\McpContext;
use Lapis\Mcp\McpServer;

it('exposes newsletter MCP tools to admins and restricts them from editors', function (): void {
    $server = $this->container->get(McpServer::class);
    $rpc = static fn (array $payload, McpContext $context): array => json_decode(
        (string) $server->handleMessage((string) json_encode($payload), $context),
        associative: true,
    );

    $adminCtx = new McpContext(transport: 'http', readOnly: false, role: Role::Admin->value);
    $editorCtx = new McpContext(transport: 'http', readOnly: false, role: Role::Editor->value);

    $adminTools = array_column($rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $adminCtx)['result']['tools'], 'name');
    $editorTools = array_column($rpc(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $editorCtx)['result']['tools'], 'name');

    expect($adminTools)
        ->toContain('newsletter_status', 'newsletter_subscribe')
        ->and($editorTools)
        ->not->toContain('newsletter_status')
        ->not->toContain('newsletter_subscribe');

    $blockedStatus = $rpc([
        'jsonrpc' => '2.0',
        'id' => 3,
        'method' => 'tools/call',
        'params' => ['name' => 'newsletter_status', 'arguments' => []],
    ], $editorCtx)['result'];

    $blockedSubscribe = $rpc([
        'jsonrpc' => '2.0',
        'id' => 4,
        'method' => 'tools/call',
        'params' => ['name' => 'newsletter_subscribe', 'arguments' => ['email' => 'alice@example.com']],
    ], $editorCtx)['result'];

    expect($blockedStatus['isError'])
        ->toBeTrue()
        ->and($blockedStatus['content'][0]['text'])
        ->toContain('administrator permission')
        ->and($blockedSubscribe['isError'])
        ->toBeTrue()
        ->and($blockedSubscribe['content'][0]['text'])
        ->toContain('administrator permission');
});

it('returns sanitized newsletter_status without ever leaking the API key', function (): void {
    $server = $this->container->get(McpServer::class);
    $callStatus = static fn (McpContext $context): array => json_decode(
        (string) $server->handleMessage(
            (string) json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/call',
                'params' => ['name' => 'newsletter_status', 'arguments' => []],
            ]),
            $context,
        ),
        associative: true,
    )['result'];

    $ctx = new McpContext(transport: 'stdio', readOnly: false);

    $unconfigured = $callStatus($ctx);

    expect($unconfigured['isError'])
        ->toBeFalse()
        ->and($unconfigured['structuredContent'])
        ->toBe([
            'configured' => false,
            'provider' => null,
            'list_id' => null,
            'double_opt_in' => true,
            'form_sync' => false,
        ]);

    $credential = self::fakeCredential('-us21');
    $this->configureNewsletter('mailchimp', credential: $credential, listId: 'audience1234', doubleOptIn: false);

    $configured = $callStatus($ctx);

    expect($configured['isError'])
        ->toBeFalse()
        ->and($configured['structuredContent'])
        ->toBe([
            'configured' => true,
            'provider' => 'mailchimp',
            'list_id' => 'au•••34',
            'double_opt_in' => false,
            'form_sync' => true,
        ])
        ->and(json_encode($configured))
        ->not->toContain($credential);
});

it('enforces read-only mode on newsletter MCP tools', function (): void {
    $server = $this->container->get(McpServer::class);
    $roCtx = new McpContext(transport: 'stdio', readOnly: true);
    $rpc = static fn (array $payload): array => json_decode(
        (string) $server->handleMessage((string) json_encode($payload), $roCtx),
        associative: true,
    );

    $roTools = array_column($rpc(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])['result']['tools'], 'name');

    expect($roTools)->toContain('newsletter_status')->not->toContain('newsletter_subscribe');

    $statusResult = $rpc([
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => ['name' => 'newsletter_status', 'arguments' => []],
    ])['result'];

    $blocked = $rpc([
        'jsonrpc' => '2.0',
        'id' => 3,
        'method' => 'tools/call',
        'params' => ['name' => 'newsletter_subscribe', 'arguments' => ['email' => 'blocked@example.com']],
    ])['result'];

    expect($statusResult['isError'])
        ->toBeFalse()
        ->and($blocked['isError'])
        ->toBeTrue()
        ->and($blocked['content'][0]['text'])
        ->toContain('read-only');
});

it('subscribes contacts via newsletter_subscribe using HttpFetcher and records an audit entry', function (): void {
    $credential = self::fakeCredential();
    $this->configureNewsletter('brevo', credential: $credential, listId: '42', doubleOptIn: true);
    $http = $this->fakeHttp(['api.brevo.com/v3/contacts' => '{"id":101}']);

    $server = $this->container->get(McpServer::class);
    $ctx = new McpContext(transport: 'stdio', readOnly: false);
    $subscribe = static fn (array $arguments): array => json_decode(
        (string) $server->handleMessage(
            (string) json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/call',
                'params' => ['name' => 'newsletter_subscribe', 'arguments' => $arguments],
            ]),
            $ctx,
        ),
        associative: true,
    )['result'];

    $ok = $subscribe(['email' => 'alice@example.com', 'name' => 'Alice']);

    expect($ok['isError'])
        ->toBeFalse()
        ->and($ok['structuredContent'])
        ->toBe([
            'ok' => true,
            'pending' => true,
            'status' => 200,
            'message' => 'Confirmation pending.',
        ])
        ->and($http->posted)
        ->toHaveCount(1)
        ->and($http->posted[0]['body'])
        ->toBe([
            'email' => 'alice@example.com',
            'listIds' => [42],
            'updateEnabled' => true,
            'attributes' => ['FIRSTNAME' => 'Alice'],
        ])
        ->and(json_encode($ok))
        ->not
        ->toContain($credential)
        ->and($this->container->get(AuditLog::class)->list(action: 'mcp.newsletter_subscribe')['total'])
        ->toBe(1);

    // Invalid e-mail returns structured failure without calling provider
    $invalidEmail = $subscribe(['email' => 'not-an-email']);

    expect($invalidEmail['isError'])
        ->toBeFalse()
        ->and($invalidEmail['structuredContent'])
        ->toBe([
            'ok' => false,
            'pending' => false,
            'status' => 0,
            'message' => 'Invalid e-mail address.',
        ])
        ->and($http->posted)
        ->toHaveCount(1);

    // Missing required email argument triggers an MCP tool error
    $missing = $subscribe([]);

    expect($missing['isError'])
        ->toBeTrue()
        ->and($missing['content'][0]['text'])
        ->toContain('email');

    // Non-string name argument triggers an MCP tool error
    $badName = $subscribe(['email' => 'bob@example.com', 'name' => 123]);

    expect($badName['isError'])
        ->toBeTrue()
        ->and($badName['content'][0]['text'])
        ->toContain('name');
});
