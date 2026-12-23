# Changelog

## 1.1.1 – 2026-12-23

- Remove the Composer advisory exception and test with the patched Tempest 3.x branch.
- Audit dependencies weekly, pin GitHub Actions and verify Packagist updates after each release.

## 1.1.0 – 2026-12-22

- Added MCP tools (`newsletter_status` and `newsletter_subscribe`) via `Lapis\Events\McpRegistering` (requires `lapis/cms` `^1.3`, gated by the `settings` administrator ability, never exposing API keys).

## 1.0.0 – 2026-12-22

Initial release: `<x-newsletter />` signup component with honeypot and rate limiting, Brevo and Mailchimp drivers, opt-in `FormSubmitted` sync, More → Newsletter editor panel, and `./lapis newsletter:status` / `newsletter:subscribe` CLI commands. English and Hungarian texts.
