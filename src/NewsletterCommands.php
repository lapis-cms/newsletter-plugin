<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

use Tempest\Console\Console;
use Tempest\Console\ConsoleCommand;
use Tempest\Console\ExitCode;

use function filter_var;
use function trim;

use const FILTER_VALIDATE_EMAIL;

/**
 * CLI helpers for inspecting newsletter setup and subscribing contacts.
 *
 * @internal
 */
final readonly class NewsletterCommands
{
    /** The console, configuration, and newsletter API client. */
    public function __construct(
        private Console $console,
        private NewsletterConfig $config,
        private NewsletterClient $client,
    ) {}

    /** Shows whether a newsletter provider is configured (never prints API keys). */
    #[ConsoleCommand(name: 'newsletter:status', description: 'Shows the newsletter provider configuration status')]
    public function status(): ExitCode
    {
        $configured = $this->config->isConfigured();

        if (! $configured) {
            $this->console->warning('Newsletter is not configured.');
            $this->console->writeln('Set NEWSLETTER_PROVIDER (brevo|mailchimp), NEWSLETTER_API_KEY, and NEWSLETTER_LIST_ID in .env.');

            return ExitCode::SUCCESS;
        }

        $provider = $this->config->provider() ?? 'unknown';
        $listId = $this->config->maskedListId() ?? '';
        $doubleOptInEnabled = $this->config->doubleOptIn();
        $doubleOptIn = $doubleOptInEnabled ? 'on' : 'off';

        $this->console->success("Newsletter is configured ({$provider}).");
        $this->console->writeln("  Provider:      {$provider}");
        $this->console->writeln("  List ID:       {$listId}");
        $this->console->writeln("  Double opt-in: {$doubleOptIn}");
        $this->console->writeln('  API key:       configured');

        return ExitCode::SUCCESS;
    }

    /** Subscribes an e-mail address to the configured newsletter list. */
    #[ConsoleCommand(name: 'newsletter:subscribe', description: 'Subscribes an e-mail address to the configured newsletter list (--name=...)')]
    public function subscribe(string $email, ?string $name = null): ExitCode
    {
        $cleanEmail = trim($email);

        if ('' === $cleanEmail || false === filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            $this->console->error('Invalid e-mail address.');

            return ExitCode::INVALID;
        }

        $configured = $this->config->isConfigured();

        if (! $configured) {
            $this->console->error('Newsletter is not configured.');

            return ExitCode::ERROR;
        }

        $result = $this->client->subscribe($cleanEmail, trim($name ?? ''));

        if (! $result->ok) {
            $this->console->error($result->message);

            return ExitCode::ERROR;
        }

        $suffix = $result->pending ? ' (confirmation pending)' : '';
        $this->console->success("Subscribed {$cleanEmail}{$suffix}.");

        return ExitCode::SUCCESS;
    }
}
