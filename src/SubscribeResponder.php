<?php

declare(strict_types=1);

namespace Lapis\Newsletter;

use Lapis\Http\EditorController;
use Lapis\Http\PassThroughExceptionRenderer;
use Tempest\Http\Request;
use Tempest\Http\Response;
use Tempest\Http\Responses\Json;
use Tempest\Http\Responses\Redirect;
use Tempest\Http\Session\Session;
use Tempest\Http\Status;

use function preg_match;
use function str_contains;
use function strtolower;
use function Tempest\Intl\translate;

/**
 * Formats newsletter signup responses as JSON (for API / htmx callers) or
 * same-site redirects with session flash state (for standard browser forms).
 *
 * @internal
 */
final readonly class SubscribeResponder
{
    /** Session flash key read by <x-newsletter /> after a redirect. */
    public const string FLASH_KEY = 'lapis.newsletter';

    /** The session storing flash feedback for redirects. */
    public function __construct(
        private Session $session,
    ) {}

    /** Builds a success answer (JSON for API/htmx, redirect with flash otherwise). */
    public function success(Request $request, SubscribeResult $result): Response
    {
        $message = translate($result->pending ? 'newsletter.pending' : 'newsletter.subscribed');
        $wantsJson = self::wantsJson($request);

        if ($wantsJson) {
            return new Json(['ok' => true, 'pending' => $result->pending, 'message' => $message], Status::OK, ['Cache-Control' => 'no-store']);
        }

        $this->session->set(self::FLASH_KEY, ['status' => 'ok', 'message' => $message]);

        return new Redirect(self::back($request));
    }

    /**
     * Builds an error answer (JSON for API/htmx, redirect with flash + old input otherwise).
     *
     * @param array{email: string, name: string} $old
     * @param array<string, string> $headers
     */
    public function error(Request $request, string $message, Status $status, array $old, array $headers = []): Response
    {
        $wantsJson = self::wantsJson($request);

        if ($wantsJson) {
            return PassThroughExceptionRenderer::mark(new Json(['ok' => false, 'message' => $message], $status, [...$headers, 'Cache-Control' => 'no-store']));
        }

        $this->session->set(self::FLASH_KEY, ['status' => 'error', 'message' => $message, 'old' => $old]);

        return new Redirect(self::back($request));
    }

    /** Whether the caller expects a JSON response (Accept: application/json or htmx). */
    private static function wantsJson(Request $request): bool
    {
        $accept = strtolower((string) $request->headers->get('accept'));

        return str_contains($accept, 'application/json') || null !== $request->headers->get('hx-request');
    }

    /** Same-site redirect path back to the page containing the signup form. */
    private static function back(Request $request): string
    {
        $referer = (string) $request->headers->get('referer');
        $host = strtolower((string) $request->headers->get('host'));
        $parts = [];
        $matched = 1 === preg_match('~^https?://([^/?#]+)(/[^?#]*)?~i', $referer, $parts);
        $refererHost = strtolower($parts[1] ?? '');
        $sameSite = $matched && '' !== $host && $refererHost === $host;
        $path = EditorController::safeRedirect($sameSite ? $parts[2] ?? '/' : '/');

        return "{$path}?newsletter=1#lapis-newsletter";
    }
}
