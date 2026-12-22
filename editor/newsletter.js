// The Newsletter panel (More → Newsletter): shows provider configuration status,
// setup guide when unconfigured, and copyable <x-newsletter /> snippets.
export default function (lapis) {
    const { h, t } = lapis;

    const providerLabel = (provider) => {
        if (provider === 'brevo') {
            return 'Brevo';
        }
        if (provider === 'mailchimp') {
            return 'Mailchimp';
        }
        return '—';
    };

    const copySnippet = (code) => {
        const button = h('button', { type: 'button', class: 'lp-btn lp-btn-secondary lp-btn-sm' }, t('newsletter.copy'));

        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(code);
                button.textContent = t('newsletter.copied');
                setTimeout(() => {
                    button.textContent = t('newsletter.copy');
                }, 1800);
            } catch {
                // Clipboard access may be unavailable on non-HTTPS origins.
            }
        });

        return h('div', { class: 'lp-action-row' },
            h('code', {}, code),
            button,
        );
    };

    lapis.registerPanel('newsletter', {
        label: t('newsletter.title'),
        render(body) {
            const state = lapis.plugin('newsletter') ?? {
                configured: false,
                provider: null,
                list_id: null,
                double_opt_in: true,
                snippet: '<x-newsletter />',
                snippet_with_name: '<x-newsletter :show-name="true" />',
            };

            const panel = h('div', { class: 'lp-plugin-panel' });

            if (state.configured) {
                panel.append(
                    h('div', { class: 'lp-callout' }, t('newsletter.configured')),
                    h('ul', { class: 'lp-kv-list' },
                        h('li', {}, h('span', { class: 'lp-kv-key' }, t('newsletter.provider')), h('span', { class: 'lp-kv-val' }, providerLabel(state.provider))),
                        h('li', {}, h('span', { class: 'lp-kv-key' }, t('newsletter.list_id')), h('span', { class: 'lp-kv-val' }, state.list_id ?? '—')),
                        h('li', {}, h('span', { class: 'lp-kv-key' }, t('newsletter.double_opt_in')), h('span', { class: 'lp-kv-val' }, t(state.double_opt_in ? 'newsletter.on' : 'newsletter.off'))),
                    ),
                );
            } else {
                const envGuide = [
                    'NEWSLETTER_PROVIDER=brevo # or mailchimp',
                    'NEWSLETTER_API_KEY=your-api-key',
                    'NEWSLETTER_LIST_ID=123',
                    'NEWSLETTER_DOUBLE_OPT_IN=true',
                ].join('\n');

                panel.append(
                    h('p', { class: 'lp-empty' }, t('newsletter.unconfigured')),
                    h('h3', { class: 'lp-group-title' }, t('newsletter.setup_title')),
                    h('pre', { class: 'lp-code-input' }, envGuide),
                );
            }

            panel.append(
                h('h3', { class: 'lp-group-title' }, t('newsletter.snippet_title')),
                h('p', { class: 'lp-help' }, t('newsletter.snippet_help')),
                copySnippet(state.snippet),
                copySnippet(state.snippet_with_name),
                h('p', { class: 'lp-help' }, t('newsletter.form_sync_hint')),
            );

            body.append(panel);
        },
    });
}
