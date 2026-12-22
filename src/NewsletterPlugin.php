<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

use Lapis\Plugins\Extend;
use Lapis\Plugins\Plugin;
use Override;

/**
 * Newsletter signup component (<x-newsletter />) and Brevo / Mailchimp sync
 * for Lapis CMS, with automatic opt-in syncing from Lapis forms, an editor
 * status panel (More → Newsletter), and CLI helpers.
 *
 * @api
 */
final class NewsletterPlugin implements Plugin
{
    /** Where signup submissions go: the plugin's route file under this prefix. */
    public const string PREFIX = 'lapis-newsletter';

    /** The plugin's name: the key of `plugins:` in lapis.config.php. */
    #[Override]
    public function name(): string
    {
        return 'newsletter';
    }

    /** Its name in `./lapis plugins`. */
    #[Override]
    public function title(): string
    {
        return 'Newsletter';
    }

    /** Registers the signup endpoint and the editor's Newsletter panel. */
    #[Override]
    public function register(Extend $lapis): void
    {
        $lapis->pages(__DIR__ . '/../pages', prefix: self::PREFIX);
        $lapis->editorScript(__DIR__ . '/../editor/newsletter.js');
    }
}
