<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

/**
 * Outcome of a newsletter subscribe request.
 *
 * @api
 */
final readonly class SubscribeResult
{
    /** Use the named factories below. */
    private function __construct(
        public bool $ok,
        public bool $pending,
        public string $message,
        public int $status,
    ) {}

    /** Contact added directly as subscribed. */
    public static function subscribed(int $status = 200): self
    {
        return new self(ok: true, pending: false, message: 'Subscribed.', status: $status);
    }

    /** Contact added as pending double opt-in confirmation. */
    public static function pendingConfirmation(int $status = 200): self
    {
        return new self(ok: true, pending: true, message: 'Confirmation pending.', status: $status);
    }

    /** Subscription failed (validation, configuration, network, or provider error). */
    public static function failed(string $message, int $status = 0): self
    {
        return new self(ok: false, pending: false, message: $message, status: $status);
    }
}
