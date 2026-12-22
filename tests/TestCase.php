<?php

declare(strict_types=1);

namespace Lapis\Newsletter\Tests;

use Lapis\Newsletter\NewsletterConfig;
use Lapis\Testing\LapisTestCase;
use Override;
use SensitiveParameter;

use function bin2hex;
use function putenv;
use function random_bytes;

/**
 * Base test case booting the minimal test site with the newsletter plugin installed.
 *
 * @internal
 */
abstract class TestCase extends LapisTestCase
{
    /** Environment keys cleared between tests so state never leaks. */
    private const array ENV_KEYS = [
        'NEWSLETTER_PROVIDER',
        'NEWSLETTER_API_KEY',
        'NEWSLETTER_LIST_ID',
        'NEWSLETTER_DOUBLE_OPT_IN',
    ];

    /** The small site the tests run on. */
    protected ?string $siteRoot = __DIR__ . '/site';

    /** Resets newsletter environment variables after each test. */
    #[Override]
    protected function tearDown(): void
    {
        foreach (self::ENV_KEYS as $key) {
            putenv($key);
        }

        parent::tearDown();
    }

    /** Generates a random fake provider token for tests (avoids hardcoded literals). */
    protected static function fakeCredential(string $suffix = ''): string
    {
        return 'test-' . bin2hex(random_bytes(8)) . $suffix;
    }

    /** Configures the newsletter plugin for the current test. */
    protected function configureNewsletter(
        string $provider,
        #[SensitiveParameter]
        string $credential,
        string $listId,
        ?bool $doubleOptIn = null,
    ): NewsletterConfig {
        $config = new NewsletterConfig(
            provider: $provider,
            apiKey: $credential,
            listId: $listId,
            doubleOptIn: $doubleOptIn,
        );
        $this->container->singleton(NewsletterConfig::class, $config);

        return $config;
    }
}
