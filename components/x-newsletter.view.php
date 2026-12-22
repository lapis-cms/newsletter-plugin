<?php
/**
 * Accessible newsletter signup form:
 *
 *   <x-newsletter />
 *   <x-newsletter :show-name="true" />
 *
 * Submits to POST /lapis-newsletter/subscribe with honeypot spam protection
 * and localized status feedback.
 */

$__attributes = [];
foreach ($attributes ?? [] as $__key => $__value) {
    $__attributes[(string) $__key] = $__value;
}

$__rawShowName = $__attributes['show-name'] ?? $__attributes['showName'] ?? false;
$__showName = is_bool($__rawShowName)
    ? $__rawShowName
    : ! in_array(strtolower(trim((string) $__rawShowName)), ['false', '0', 'no', 'off'], true);

$__extraClass = is_string($__attributes['class'] ?? null) ? trim($__attributes['class']) : '';
$__formClass = '' === $__extraClass ? 'lapis-newsletter' : 'lapis-newsletter ' . $__extraClass;
$__buttonText = is_string($__attributes['button'] ?? null) && '' !== trim($__attributes['button'])
    ? trim($__attributes['button'])
    : \Tempest\Intl\translate('newsletter.submit');

/** @var mixed $__flash */
$__flash = \Tempest\Container\get(\Tempest\Http\Session\Session::class)->consume(\Lapis\Newsletter\SubscribeHandler::FLASH_KEY);
$__state = is_array($__flash) ? $__flash : [];
$__status = is_string($__state['status'] ?? null) ? $__state['status'] : '';
$__message = is_string($__state['message'] ?? null) ? $__state['message'] : '';
$__old = is_array($__state['old'] ?? null) ? $__state['old'] : [];
$__oldEmail = is_string($__old['email'] ?? null) ? $__old['email'] : '';
$__oldName = is_string($__old['name'] ?? null) ? $__old['name'] : '';
?>
<form id="lapis-newsletter" action="/lapis-newsletter/subscribe" method="post" :class="$__formClass" :aria-label="\Tempest\Intl\translate('newsletter.form_label')">
    <p :if="'ok' === $__status" class="lapis-newsletter-message lapis-newsletter-success" role="status">{{ $__message }}</p>
    <p :if="'error' === $__status" class="lapis-newsletter-message lapis-newsletter-error" role="alert">{{ $__message }}</p>

    <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true">
        <label for="lapis-newsletter-website">{{ \Tempest\Intl\translate('newsletter.honeypot_label') }}</label>
        <input type="text" id="lapis-newsletter-website" name="_website" value="" tabindex="-1" autocomplete="off">
    </div>

    <div :if="$__showName" class="lapis-newsletter-field">
        <label for="lapis-newsletter-name">{{ \Tempest\Intl\translate('newsletter.name_label') }}</label>
        <input type="text" id="lapis-newsletter-name" name="name" :value="$__oldName" :placeholder="\Tempest\Intl\translate('newsletter.name_placeholder')" autocomplete="given-name">
    </div>

    <div class="lapis-newsletter-field">
        <label for="lapis-newsletter-email">{{ \Tempest\Intl\translate('newsletter.email_label') }}</label>
        <input type="email" id="lapis-newsletter-email" name="email" :value="$__oldEmail" :placeholder="\Tempest\Intl\translate('newsletter.email_placeholder')" autocomplete="email" required>
    </div>

    <button type="submit" class="lapis-newsletter-button">{{ $__buttonText }}</button>
</form>
