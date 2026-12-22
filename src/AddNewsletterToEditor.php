<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

use Lapis\Events\EditorStateBuilding;
use Tempest\EventBus\EventHandler;

/**
 * Hands sanitized newsletter status (never the API key) to the editor's
 * Newsletter panel (`lapis.plugin('newsletter')`).
 *
 * @internal
 */
final readonly class AddNewsletterToEditor
{
    /** The newsletter configuration. */
    public function __construct(
        private NewsletterConfig $config,
    ) {}

    /** Populates `plugins.newsletter` in the editor state. */
    #[EventHandler]
    public function __invoke(EditorStateBuilding $event): void
    {
        $event->plugin('newsletter', [
            'configured' => $this->config->isConfigured(),
            'provider' => $this->config->provider(),
            'list_id' => $this->config->maskedListId(),
            'double_opt_in' => $this->config->doubleOptIn(),
            'snippet' => '<x-newsletter />',
            'snippet_with_name' => '<x-newsletter :show-name="true" />',
        ]);
    }
}
