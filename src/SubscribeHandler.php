<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

use Lapis\Database\RateLimiter;
use Tempest\Http\Request;
use Tempest\Http\Response;
use Tempest\Http\Status;
use Tempest\Log\Logger;

use function filter_var;
use function is_string;
use function mb_substr;
use function Tempest\Intl\translate;
use function trim;

use const FILTER_VALIDATE_EMAIL;

/**
 * Handles POST /lapis-newsletter/subscribe submissions: honeypot filtering,
 * per-IP rate limiting, e-mail validation, and provider sync.
 *
 * @internal
 */
final readonly class SubscribeHandler
{
    /** Session flash key read by <x-newsletter /> after a redirect. */
    public const string FLASH_KEY = SubscribeResponder::FLASH_KEY;

    /** Honeypot field name matching Lapis SpamGuard conventions. */
    public const string HONEYPOT = '_website';

    /** Maximum signup attempts per IP within the rate-limit window. */
    private const int MAX_ATTEMPTS = 10;

    /** Rate-limit window length in seconds. */
    private const int WINDOW_SECONDS = 60;

    /** The client, config, rate limiter, responder, and logger. */
    public function __construct(
        private NewsletterClient $client,
        private NewsletterConfig $config,
        private RateLimiter $rateLimiter,
        private SubscribeResponder $responder,
        private Logger $logger,
    ) {}

    /** Processes a newsletter subscription request. */
    public function handle(Request $request): Response
    {
        $body = $request->body;
        $honeypot = self::stringField($body, self::HONEYPOT);

        // Silently accept bots without calling the newsletter provider API.
        if ('' !== $honeypot) {
            $doubleOptIn = $this->config->doubleOptIn();

            return $this->responder->success($request, $doubleOptIn ? SubscribeResult::pendingConfirmation() : SubscribeResult::subscribed());
        }

        $ip = $request->ip?->toString() ?? 'unknown';
        ['hits' => $hits, 'retryAfter' => $retryAfter] = $this->rateLimiter->hit("lapis-newsletter|{$ip}", self::WINDOW_SECONDS);

        $email = self::stringField($body, 'email');
        $name = mb_substr(self::stringField($body, 'name'), start: 0, length: 200);
        $old = ['email' => mb_substr($email, start: 0, length: 320), 'name' => $name];

        if ($hits > self::MAX_ATTEMPTS) {
            return $this->responder->error($request, translate('newsletter.rate_limited'), Status::TOO_MANY_REQUESTS, $old, ['Retry-After' => (string) $retryAfter]);
        }

        if (false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->responder->error($request, translate('newsletter.invalid_email'), Status::UNPROCESSABLE_CONTENT, $old);
        }

        $result = $this->client->subscribe($email, $name);

        if ($result->ok) {
            return $this->responder->success($request, $result);
        }

        $this->logger->warning("Newsletter signup failed: {$result->message}");
        $configured = $this->config->isConfigured();

        return $this->responder->error($request, translate('newsletter.failed'), $configured ? Status::BAD_GATEWAY : Status::SERVICE_UNAVAILABLE, $old);
    }

    /**
     * Extracts a trimmed string field from the request body.
     *
     * @param array<array-key, mixed> $body
     */
    private static function stringField(array $body, string $name): string
    {
        /** @var mixed $value */
        $value = $body[$name] ?? '';

        return is_string($value) ? trim($value) : '';
    }
}
