<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

use Lapis\Audit\AuditLog;
use Lapis\Events\McpRegistering;
use Lapis\Mcp\McpContext;
use Lapis\Mcp\McpException;
use Lapis\Mcp\McpTool;
use Tempest\EventBus\EventHandler;

use function is_string;
use function trim;

/**
 * Exposes newsletter status and subscribe tools over Lapis's MCP server.
 * API keys are never returned or exposed through MCP responses.
 *
 * @internal
 */
final readonly class AddNewsletterMcp
{
    /** The newsletter configuration, API client, and audit log. */
    public function __construct(
        private NewsletterConfig $config,
        private NewsletterClient $client,
        private AuditLog $audit,
    ) {}

    /** Registers `newsletter_status` and `newsletter_subscribe` MCP tools. */
    #[EventHandler]
    public function __invoke(McpRegistering $event): void
    {
        $event->tool(new McpTool(
            name: 'newsletter_status',
            description: 'Returns sanitized newsletter configuration status (provider, masked list ID, double opt-in, and automatic form sync). Never exposes the API key.',
            properties: [],
            required: [],
            handler: $this->status(...),
            readOnly: true,
            idempotent: true,
            ability: 'settings',
        ));

        $event->tool(new McpTool(
            name: 'newsletter_subscribe',
            description: 'Subscribes an e-mail address (and optional first name) to the configured newsletter provider.',
            properties: [
                'email' => ['type' => 'string', 'description' => 'E-mail address to subscribe.'],
                'name' => ['type' => 'string', 'description' => 'Optional first name for the subscriber.'],
            ],
            required: ['email'],
            handler: $this->subscribe(...),
            readOnly: false,
            destructive: false,
            idempotent: true,
            ability: 'settings',
        ));
    }

    /**
     * Returns sanitized newsletter configuration state without the API key.
     *
     * @return array{configured: bool, provider: 'brevo'|'mailchimp'|null, list_id: ?string, double_opt_in: bool, form_sync: bool}
     */
    private function status(): array
    {
        $configured = $this->config->isConfigured();

        return [
            'configured' => $configured,
            'provider' => $this->config->provider(),
            'list_id' => $this->config->maskedListId(),
            'double_opt_in' => $this->config->doubleOptIn(),
            'form_sync' => $configured,
        ];
    }

    /**
     * Subscribes a contact to the configured newsletter provider.
     *
     * @param array<string, mixed> $args
     * @return array{ok: bool, pending: bool, status: int, message: string}
     * @throws McpException on missing or invalid arguments
     */
    private function subscribe(array $args, McpContext $context): array
    {
        /** @var mixed $rawEmail */
        $rawEmail = $args['email'] ?? null;

        if (! is_string($rawEmail) || '' === trim($rawEmail)) {
            throw McpException::tool("Missing required string argument 'email'.");
        }

        /** @var mixed $rawName */
        $rawName = $args['name'] ?? null;

        if (null !== $rawName && ! is_string($rawName)) {
            throw McpException::tool("Argument 'name' must be a string.");
        }

        $email = trim($rawEmail);
        $name = is_string($rawName) ? trim($rawName) : '';
        $result = $this->client->subscribe($email, $name);

        if ($result->ok) {
            $this->audit->record(
                'mcp.newsletter_subscribe',
                $email,
                detail: $context->auditDetail(['provider' => $this->config->provider(), 'pending' => $result->pending]),
                userId: $context->userId,
            );
        }

        return [
            'ok' => $result->ok,
            'pending' => $result->pending,
            'status' => $result->status,
            'message' => $result->message,
        ];
    }
}
