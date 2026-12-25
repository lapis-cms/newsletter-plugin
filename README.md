# Lapis newsletter

Collect newsletter signups on your [Lapis CMS](https://lapis-cms.dev) site and sync them with Brevo or Mailchimp. Add `<x-newsletter />` or use an existing form with an opt-in field. Check the sync status under **More → Newsletter**.

The plugin includes command-line tools. A hidden field helps detect bots, and a rate limit restricts repeated requests from the same IP address.

```bash
composer require lapis/newsletter
```

## 1. Configure `.env`

Choose **Brevo** or **Mailchimp**:

### Brevo

```dotenv
NEWSLETTER_PROVIDER=brevo
NEWSLETTER_API_KEY=xkeysib-your-brevo-api-key
NEWSLETTER_LIST_ID=42
NEWSLETTER_DOUBLE_OPT_IN=true
```

### Mailchimp

```dotenv
NEWSLETTER_PROVIDER=mailchimp
NEWSLETTER_API_KEY=your-mailchimp-key-us21
NEWSLETTER_LIST_ID=a1b2c3d4e5
NEWSLETTER_DOUBLE_OPT_IN=true
```

For Mailchimp, the datacenter prefix (such as `us21`) is extracted automatically from the API key suffix. Set `NEWSLETTER_DOUBLE_OPT_IN=false` to subscribe contacts immediately (`subscribed`) instead of `pending` confirmation.

API keys are never logged, exposed to the editor, or printed by CLI commands.

## 2. Embed `<x-newsletter />`

Place the signup component in any page template or layout:

```html
<x-newsletter />
```

Include an optional first-name input:

```html
<x-newsletter :show-name="true" />
```

Submissions post to `POST /lapis-newsletter/subscribe`. Requests with `Accept: application/json` or `HX-Request` receive a JSON response (`{ "ok": true, "pending": true, "message": "..." }`). For a standard browser submission, the visitor returns to the page and sees a status message.

## 3. Sync Lapis forms automatically

Any Lapis form (`forms/*.php`) that includes an `email` field and a `newsletter` or `subscribe` checkbox syncs opted-in visitors automatically on submission:

```php
<?php

declare(strict_types=1);

use Lapis\Forms\Fields\Checkbox;
use Lapis\Forms\Fields\Email;
use Lapis\Forms\Fields\Text;
use Lapis\Forms\Form;

return new Form(
    title: 'Contact',
    fields: [
        'name' => new Text('Name'),
        'email' => new Email('E-mail', required: true),
        'newsletter' => new Checkbox('Subscribe to our newsletter'),
    ],
);
```

Sync errors are caught and logged so visitor form submissions never fail.

## 4. CLI, Editor panel & MCP

- `./lapis newsletter:status` — shows provider, list ID, and double opt-in state.
- `./lapis newsletter:subscribe alice@example.com --name="Alice"` — subscribes a contact from the command line.
- **More → Newsletter** in the Lapis editor shows configuration status, `.env` setup instructions when unconfigured, and copyable `<x-newsletter />` snippets.
- **MCP tools** (requires `lapis/cms` `^1.3`, administrator `settings` ability):
  - `newsletter_status` (read-only): returns sanitized configuration status (`configured`, `provider`, masked `list_id`, `double_opt_in`, `form_sync`) without ever exposing the API key.
  - `newsletter_subscribe` (write, audited): subscribes an `email` (and optional `name`) to the configured provider.

## Translations

All strings live under `newsletter.*` (English and Hungarian included). Override any key in your site's `app/localization.<locale>.yml`.
