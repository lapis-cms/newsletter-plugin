<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

use SensitiveParameter;

use function ctype_digit;
use function preg_match;
use function strtolower;

/**
 * Supported newsletter providers and their credential validation rules.
 *
 * @api
 */
enum NewsletterProvider: string
{
    /** Brevo (formerly Sendinblue) Contacts API. */
    case Brevo = 'brevo';

    /** Mailchimp Marketing API 3.0. */
    case Mailchimp = 'mailchimp';

    /** Extracts the Mailchimp datacenter prefix from an API key suffix (e.g. `key-us21` -> `us21`). */
    public static function mailchimpDatacenter(#[SensitiveParameter] string $apiKey): ?string
    {
        $matches = [];
        $matched = 1 === preg_match('/-([a-z0-9]+)$/i', $apiKey, $matches);

        return $matched ? strtolower($matches[1] ?? '') : null;
    }

    /** Whether the given API key and list ID satisfy this provider's format requirements. */
    public function accepts(#[SensitiveParameter] string $apiKey, string $listId): bool
    {
        if (self::Brevo === $this) {
            return ctype_digit($listId) && (int) $listId > 0;
        }

        return null !== self::mailchimpDatacenter($apiKey);
    }
}
