<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

use SensitiveParameter;

use function in_array;
use function is_bool;
use function is_string;
use function strlen;
use function strtolower;
use function substr;
use function Tempest\env;
use function trim;

/**
 * Newsletter provider configuration read from .env (with optional explicit
 * values for tests). API keys are never exposed in debug info or status output.
 *
 * @api
 */
final readonly class NewsletterConfig
{
    /** Brevo provider identifier. */
    public const string PROVIDER_BREVO = NewsletterProvider::Brevo->value;

    /** Mailchimp provider identifier. */
    public const string PROVIDER_MAILCHIMP = NewsletterProvider::Mailchimp->value;

    /** Explicit values override .env when provided (null reads from .env). */
    public function __construct(
        private ?string $provider = null,
        #[SensitiveParameter]
        private ?string $apiKey = null,
        private ?string $listId = null,
        private ?bool $doubleOptIn = null,
    ) {}

    /**
     * Active provider ('brevo' or 'mailchimp'), or null if unset/unsupported.
     *
     * @return 'brevo'|'mailchimp'|null
     */
    public function provider(): ?string
    {
        return NewsletterProvider::tryFrom(strtolower(self::resolve($this->provider, 'NEWSLETTER_PROVIDER') ?? ''))?->value;
    }

    /** Configured API key, or null when missing. */
    public function apiKey(): ?string
    {
        return self::resolve($this->apiKey, 'NEWSLETTER_API_KEY');
    }

    /** Configured list ID (Brevo numeric ID or Mailchimp audience ID), or null. */
    public function listId(): ?string
    {
        return self::resolve($this->listId, 'NEWSLETTER_LIST_ID');
    }

    /** Masked list ID safe for editor display (short IDs shown, longer IDs partially masked). */
    public function maskedListId(): ?string
    {
        $listId = $this->listId();

        if (null === $listId || strlen($listId) <= 4) {
            return $listId;
        }

        return substr($listId, offset: 0, length: 2) . '•••' . substr($listId, offset: -2);
    }

    /** Whether double opt-in is enabled (defaults to true). */
    public function doubleOptIn(): bool
    {
        /** @var mixed $raw */
        $raw = $this->doubleOptIn ?? env('NEWSLETTER_DOUBLE_OPT_IN', default: true);

        if (is_bool($raw)) {
            return $raw;
        }

        return ! is_string($raw) || ! in_array(strtolower(trim($raw)), ['false', '0', 'no', 'off'], strict: true);
    }

    /** Extracts the Mailchimp datacenter prefix from the API key suffix (e.g. `key-us21` -> `us21`). */
    public function mailchimpDatacenter(): ?string
    {
        return NewsletterProvider::mailchimpDatacenter($this->apiKey() ?? '');
    }

    /** Whether all required credentials for the selected provider are present and valid. */
    public function isConfigured(): bool
    {
        $provider = NewsletterProvider::tryFrom($this->provider() ?? '');
        $apiKey = $this->apiKey();
        $listId = $this->listId();

        return null !== $provider && null !== $apiKey && null !== $listId && $provider->accepts($apiKey, $listId);
    }

    /**
     * Redacts the API key in debug dumps.
     *
     * @return array{provider: ?string, apiKey: string, listId: ?string, doubleOptIn: bool}
     */
    public function __debugInfo(): array
    {
        $apiKey = $this->apiKey();

        return [
            'provider' => $this->provider(),
            'apiKey' => null === $apiKey ? '[unset]' : '[redacted]',
            'listId' => $this->maskedListId(),
            'doubleOptIn' => $this->doubleOptIn(),
        ];
    }

    /** Resolves an explicit override or reads a trimmed non-empty string from .env. */
    private static function resolve(?string $explicit, string $envKey): ?string
    {
        /** @var mixed $raw */
        $raw = $explicit ?? env($envKey);
        $trimmed = is_string($raw) ? trim($raw) : '';

        return '' === $trimmed ? null : $trimmed;
    }
}
