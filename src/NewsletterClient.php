<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

use Lapis\Assets\HttpFetcher;
use Lapis\Assets\HttpResult;
use SensitiveParameter;

use function base64_encode;
use function filter_var;
use function md5;
use function rawurlencode;
use function strtolower;
use function trim;

use const FILTER_VALIDATE_EMAIL;

/**
 * Subscribes contacts to Brevo or Mailchimp via Lapis's HttpFetcher.
 * API keys are sent only in provider request headers and never logged or returned.
 *
 * @api
 */
final readonly class NewsletterClient
{
    /** Brevo contacts endpoint. */
    private const string BREVO_URL = 'https://api.brevo.com/v3/contacts';

    /** The configuration and HTTP transport. */
    public function __construct(
        private NewsletterConfig $config,
        private HttpFetcher $http,
    ) {}

    /** Subscribes an e-mail address (and optional first name) to the configured provider. */
    public function subscribe(string $email, string $name = ''): SubscribeResult
    {
        $cleanEmail = trim($email);
        $cleanName = trim($name);

        if (false === filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return SubscribeResult::failed('Invalid e-mail address.');
        }

        $configured = $this->config->isConfigured();
        $apiKey = $this->config->apiKey();
        $listId = $this->config->listId();

        if (! $configured || null === $apiKey || null === $listId) {
            return SubscribeResult::failed('Newsletter provider is not configured.');
        }

        $provider = $this->config->provider();

        if (NewsletterConfig::PROVIDER_BREVO === $provider) {
            return $this->subscribeBrevo($cleanEmail, $cleanName, $apiKey, $listId);
        }

        return $this->subscribeMailchimp($cleanEmail, $cleanName, $apiKey, $listId);
    }

    /** Sends a contact upsert request to Brevo. */
    private function subscribeBrevo(string $email, string $name, #[SensitiveParameter] string $apiKey, string $listId): SubscribeResult
    {
        $payload = [
            'email' => $email,
            'listIds' => [(int) $listId],
            'updateEnabled' => true,
        ];

        if ('' !== $name) {
            $payload['attributes'] = ['FIRSTNAME' => $name];
        }

        $response = $this->http->postJson(self::BREVO_URL, $payload, [
            'api-key' => $apiKey,
            'Accept' => 'application/json',
        ]);

        return $this->toResult($response);
    }

    /** Sends a member upsert request to Mailchimp using HTTP method override for PUT. */
    private function subscribeMailchimp(string $email, string $name, #[SensitiveParameter] string $apiKey, string $listId): SubscribeResult
    {
        $datacenter = $this->config->mailchimpDatacenter() ?? '';
        $doubleOptIn = $this->config->doubleOptIn();
        $subscriberHash = md5(strtolower($email));
        $url = "https://{$datacenter}.api.mailchimp.com/3.0/lists/" . rawurlencode($listId) . "/members/{$subscriberHash}";

        $payload = [
            'email_address' => $email,
            'status_if_new' => $doubleOptIn ? 'pending' : 'subscribed',
        ];

        if ('' !== $name) {
            $payload['merge_fields'] = ['FNAME' => $name];
        }

        $response = $this->http->postJson($url, $payload, [
            'Authorization' => 'Basic ' . base64_encode("anystring:{$apiKey}"),
            'Accept' => 'application/json',
            'X-HTTP-Method-Override' => 'PUT',
        ]);

        return $this->toResult($response);
    }

    /** Converts a provider HTTP response into a sanitized SubscribeResult (never exposing secrets). */
    private function toResult(HttpResult $response): SubscribeResult
    {
        if (! $response->ok()) {
            return 0 === $response->status
                ? SubscribeResult::failed('Could not reach newsletter provider.')
                : SubscribeResult::failed("Newsletter provider rejected the request (HTTP {$response->status}).", $response->status);
        }

        $doubleOptIn = $this->config->doubleOptIn();

        return $doubleOptIn ? SubscribeResult::pendingConfirmation($response->status) : SubscribeResult::subscribed($response->status);
    }
}
