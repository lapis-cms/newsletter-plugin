<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

use Lapis\Events\FormSubmitted;
use Tempest\EventBus\EventHandler;
use Tempest\Log\Logger;
use Throwable;

use function filter_var;
use function in_array;
use function is_bool;
use function is_int;
use function is_string;
use function strtolower;
use function trim;

use const FILTER_VALIDATE_EMAIL;

/**
 * Automatically subscribes visitors who opt in via a `newsletter` or `subscribe`
 * field on any Lapis form. Transport errors are caught and logged so form
 * submissions never fail.
 *
 * @internal
 */
final readonly class SyncFormSubmission
{
    /** The newsletter configuration, client, and logger. */
    public function __construct(
        private NewsletterConfig $config,
        private NewsletterClient $client,
        private Logger $logger,
    ) {}

    /** Syncs opted-in form submissions to the configured newsletter provider. */
    #[EventHandler]
    public function __invoke(FormSubmitted $event): void
    {
        $configured = $this->config->isConfigured();
        $optedIn = self::isTruthy($event->values['newsletter'] ?? null) || self::isTruthy($event->values['subscribe'] ?? null);
        $email = self::extractEmail($event->values);

        if (! $configured || ! $optedIn || null === $email) {
            return;
        }

        /** @var mixed $rawName */
        $rawName = $event->values['name'] ?? $event->values['first_name'] ?? '';
        $name = is_string($rawName) ? trim($rawName) : '';

        try {
            $result = $this->client->subscribe($email, $name);

            if (! $result->ok) {
                $this->logger->warning("Newsletter sync failed for form {$event->form} (#{$event->id}): {$result->message}");
            }
        } catch (Throwable $exception) {
            $this->logger->error("Newsletter sync error for form {$event->form} (#{$event->id}): " . $exception->getMessage());
        }
    }

    /**
     * Whether a submitted checkbox/field value represents opt-in consent.
     *
     * @pure
     */
    private static function isTruthy(mixed $value): bool
    {
        return match (true) {
            is_bool($value) => $value,
            is_int($value) => 0 !== $value,
            is_string($value) => in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], strict: true),
            default => false,
        };
    }

    /**
     * Extracts and validates the `email` field from submitted form values.
     *
     * @param array<string, mixed> $values
     */
    private static function extractEmail(array $values): ?string
    {
        /** @var mixed $raw */
        $raw = $values['email'] ?? null;
        $email = is_string($raw) ? trim($raw) : '';

        return '' !== $email && false !== filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}
