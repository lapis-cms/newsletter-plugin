<?php

declare(strict_types=1);

use Lapis\Events\FormSubmitted;
use Lapis\Newsletter\NewsletterClient;
use Lapis\Newsletter\NewsletterConfig;
use Symfony\Component\Yaml\Yaml;
use Tempest\Http\Status;

use function Tempest\Container\get;
use function Tempest\EventBus\event;

it('is discovered by Lapis', function (): void {
    $this->assertPluginLoaded('newsletter');
});

it('subscribes via Brevo with api-key header, integer listIds, updateEnabled and optional FIRSTNAME', function (): void {
    $credential = self::fakeCredential();
    $this->configureNewsletter('brevo', credential: $credential, listId: '42');
    $http = $this->fakeHttp(['api.brevo.com/v3/contacts' => '{"id":99}']);

    $result = get(NewsletterClient::class)->subscribe('alice@example.com', 'Alice');

    expect($result->ok)
        ->toBeTrue()
        ->and($result->pending)
        ->toBeTrue()
        ->and($http->posted)
        ->toHaveCount(1)
        ->and($http->posted[0]['url'])
        ->toBe('https://api.brevo.com/v3/contacts')
        ->and($http->posted[0]['headers']['api-key'])
        ->toBe($credential)
        ->and($http->posted[0]['body'])
        ->toBe([
            'email' => 'alice@example.com',
            'listIds' => [42],
            'updateEnabled' => true,
            'attributes' => ['FIRSTNAME' => 'Alice'],
        ]);

    // Without a name, attributes are omitted so Brevo does not receive an empty array.
    $resultNoName = get(NewsletterClient::class)->subscribe('bob@example.com');

    expect($resultNoName->ok)
        ->toBeTrue()
        ->and($http->posted[1]['body'])
        ->toBe([
            'email' => 'bob@example.com',
            'listIds' => [42],
            'updateEnabled' => true,
        ]);
});

it('subscribes via Mailchimp extracting datacenter, md5 member hash, Basic auth, and double opt-in flag', function (): void {
    $credential = self::fakeCredential('-us21');
    $this->configureNewsletter('mailchimp', credential: $credential, listId: 'aud12345', doubleOptIn: true);
    $http = $this->fakeHttp(['us21.api.mailchimp.com/3.0/lists/aud12345/members/*' => '{"status":"pending"}']);

    $result = get(NewsletterClient::class)->subscribe('Alice@Example.com', 'Alice');
    $expectedHash = md5('alice@example.com');

    expect($result->ok)
        ->toBeTrue()
        ->and($result->pending)
        ->toBeTrue()
        ->and($http->posted)
        ->toHaveCount(1)
        ->and($http->posted[0]['url'])
        ->toBe("https://us21.api.mailchimp.com/3.0/lists/aud12345/members/{$expectedHash}")
        ->and($http->posted[0]['headers']['Authorization'])
        ->toBe('Basic ' . base64_encode("anystring:{$credential}"))
        ->and($http->posted[0]['headers']['X-HTTP-Method-Override'])
        ->toBe('PUT')
        ->and($http->posted[0]['body'])
        ->toBe([
            'email_address' => 'Alice@Example.com',
            'status_if_new' => 'pending',
            'merge_fields' => ['FNAME' => 'Alice'],
        ]);
});

it('sets Mailchimp status_if_new to subscribed when double opt-in is disabled', function (): void {
    $this->configureNewsletter('mailchimp', credential: self::fakeCredential('-eu4'), listId: 'aud999', doubleOptIn: false);
    $http = $this->fakeHttp(['eu4.api.mailchimp.com/3.0/lists/aud999/members/*' => '{"status":"subscribed"}']);

    $result = get(NewsletterClient::class)->subscribe('bob@example.com');

    expect($result->ok)
        ->toBeTrue()
        ->and($result->pending)
        ->toBeFalse()
        ->and($http->posted[0]['body'])
        ->toBe([
            'email_address' => 'bob@example.com',
            'status_if_new' => 'subscribed',
        ]);
});

it('reads configuration from environment variables and redacts API keys in debug info', function (): void {
    $credential = self::fakeCredential('-us19');
    putenv('NEWSLETTER_PROVIDER=mailchimp');
    putenv("NEWSLETTER_API_KEY={$credential}");
    putenv('NEWSLETTER_LIST_ID=abc1234567');
    putenv('NEWSLETTER_DOUBLE_OPT_IN=false');

    $config = new NewsletterConfig();

    expect($config->isConfigured())
        ->toBeTrue()
        ->and($config->provider())
        ->toBe('mailchimp')
        ->and($config->mailchimpDatacenter())
        ->toBe('us19')
        ->and($config->doubleOptIn())
        ->toBeFalse()
        ->and($config->maskedListId())
        ->toBe('ab•••67')
        ->and(json_encode($config->__debugInfo()))
        ->not->toContain($credential);
});

it('renders the accessible <x-newsletter /> component with optional name input', function (): void {
    $defaultHtml = $this->visit('/newsletter')->assertOk()->body;

    expect($defaultHtml)
        ->toContain('action="/lapis-newsletter/subscribe"')
        ->toContain('name="email"')
        ->toContain('name="_website"')
        ->toContain('Subscribe')
        ->not->toContain('name="name"');

    $withNameHtml = $this->visit('/newsletter-name')->assertOk()->body;

    expect($withNameHtml)
        ->toContain('action="/lapis-newsletter/subscribe"')
        ->toContain('name="name"')
        ->toContain('name="email"');
});

it('handles POST /lapis-newsletter/subscribe for valid, invalid, honeypot, redirect flash, and rate limits', function (): void {
    $this->configureNewsletter('brevo', credential: self::fakeCredential(), listId: '7', doubleOptIn: false);
    $http = $this->fakeHttp(['api.brevo.com/v3/contacts' => '{"id":1}']);

    // Valid JSON request
    $okResponse = $this->http->post(
        '/lapis-newsletter/subscribe',
        ['email' => 'reader@example.com', 'name' => 'Reader', '_website' => ''],
        headers: ['Accept' => 'application/json'],
    );
    $okResponse->assertOk()->assertJsonContains(['ok' => true, 'pending' => false]);

    expect($http->posted)->toHaveCount(1);

    // Valid HTMX request also receives JSON
    $htmxResponse = $this->http->post(
        '/lapis-newsletter/subscribe',
        ['email' => 'htmx@example.com', '_website' => ''],
        headers: ['HX-Request' => 'true'],
    );
    $htmxResponse->assertOk()->assertJsonContains(['ok' => true, 'pending' => false]);

    expect($http->posted)->toHaveCount(2);

    // Invalid e-mail returns 422 without calling provider
    $badResponse = $this->http->post(
        '/lapis-newsletter/subscribe',
        ['email' => 'not-an-email', '_website' => ''],
        headers: ['Accept' => 'application/json'],
    );
    $badResponse->assertStatus(Status::UNPROCESSABLE_CONTENT);

    expect($http->posted)->toHaveCount(2);

    // Honeypot filled: silently accepted with 200 without calling provider
    $botResponse = $this->http->post(
        '/lapis-newsletter/subscribe',
        ['email' => 'bot@spam.example', '_website' => 'https://spam.example'],
        headers: ['Accept' => 'application/json'],
    );
    $botResponse->assertOk();

    expect($http->posted)->toHaveCount(2);

    // Standard browser submission redirects back and displays flash state on the page
    $redirect = $this->http->post(
        '/lapis-newsletter/subscribe',
        ['email' => 'browser@example.com', '_website' => ''],
        headers: ['Host' => 'example.test', 'Referer' => 'https://example.test/newsletter'],
    );
    $redirect->assertRedirect('/newsletter?newsletter=1#lapis-newsletter');

    $after = $this->visit('/newsletter')->assertOk();
    $this->assertSeeText($after, 'Thanks for subscribing!');

    // Rate limiting kicks in after exceeding the per-IP threshold (10/min)
    for ($i = 0; $i < 8; $i++) {
        $this->http->post(
            '/lapis-newsletter/subscribe',
            ['email' => "user{$i}@example.com", '_website' => ''],
            headers: ['Accept' => 'application/json'],
        );
    }

    $limited = $this->http->post(
        '/lapis-newsletter/subscribe',
        ['email' => 'too-many@example.com', '_website' => ''],
        headers: ['Accept' => 'application/json'],
    );
    $limited->assertStatus(Status::TOO_MANY_REQUESTS);
    $this->assertHeaderContains($limited, 'Retry-After', '');
});

it('syncs FormSubmitted events only when newsletter or subscribe is truthy and catches transport failures', function (): void {
    $this->configureNewsletter('brevo', credential: self::fakeCredential(), listId: '12');
    $http = $this->fakeHttp(['api.brevo.com/v3/contacts' => '{"id":1}']);

    // Unchecked: does not call provider
    event(new FormSubmitted('contact', 1, ['email' => 'no@example.com', 'newsletter' => false]));
    event(new FormSubmitted('contact', 2, ['email' => 'also-no@example.com']));

    expect($http->posted)->toBeEmpty();

    // Checked via `newsletter`
    event(new FormSubmitted('contact', 3, ['email' => 'yes@example.com', 'name' => 'Jane', 'newsletter' => true]));

    expect($http->posted)
        ->toHaveCount(1)
        ->and($http->posted[0]['body'])
        ->toMatchArray(['email' => 'yes@example.com', 'attributes' => ['FIRSTNAME' => 'Jane']]);

    // Checked via `subscribe`
    event(new FormSubmitted('contact', 4, ['email' => 'sub@example.com', 'subscribe' => '1']));

    expect($http->posted)
        ->toHaveCount(2)
        ->and($http->posted[1]['body']['email'])
        ->toBe('sub@example.com');

    // Transport failure (status 0) never throws out of the event listener
    $http->respond('api.brevo.com/v3/contacts', '', status: 0);
    event(new FormSubmitted('contact', 5, ['email' => 'fail@example.com', 'newsletter' => true]));

    expect($http->posted)->toHaveCount(3);
});

it('hands sanitized configuration status to the editor without leaking the API key', function (): void {
    $this->actingAsEditor();

    $unconfigured = $this->editorState('/')['plugins']['newsletter'];

    expect($unconfigured)->toMatchArray([
        'configured' => false,
        'provider' => null,
        'list_id' => null,
        'double_opt_in' => true,
        'snippet' => '<x-newsletter />',
    ]);

    $credential = self::fakeCredential('-us21');
    $this->configureNewsletter('mailchimp', credential: $credential, listId: 'audience1234', doubleOptIn: false);
    $state = $this->editorState('/');

    expect($state['plugins']['newsletter'])
        ->toMatchArray([
            'configured' => true,
            'provider' => 'mailchimp',
            'list_id' => 'au•••34',
            'double_opt_in' => false,
        ])
        ->and(json_encode($state))
        ->not->toContain($credential);
});

it('runs newsletter:status and newsletter:subscribe CLI commands cleanly', function (): void {
    $this->console
        ->call('newsletter:status')
        ->assertSuccess()
        ->assertContains('Newsletter is not configured');

    $credential = self::fakeCredential();
    $this->configureNewsletter('brevo', credential: $credential, listId: '99', doubleOptIn: true);
    $http = $this->fakeHttp(['api.brevo.com/v3/contacts' => '{"id":5}']);

    $this->console
        ->call('newsletter:status')
        ->assertSuccess()
        ->assertContains('brevo')
        ->assertContains('99')
        ->assertDoesNotContain($credential);

    $this->console
        ->call('newsletter:subscribe cli@example.com --name=CliUser')
        ->assertSuccess()
        ->assertContains('Subscribed cli@example.com');

    expect($http->posted)
        ->toHaveCount(1)
        ->and($http->posted[0]['body'])
        ->toMatchArray([
            'email' => 'cli@example.com',
            'attributes' => ['FIRSTNAME' => 'CliUser'],
        ]);

    $this->console
        ->call('newsletter:subscribe not-valid')
        ->assertExitCode(Tempest\Console\ExitCode::INVALID);
});

it('rejects invalid provider credentials without sending requests', function (): void {
    $badBrevo = $this->configureNewsletter('brevo', credential: self::fakeCredential(), listId: 'not-numeric');
    expect($badBrevo->isConfigured())->toBeFalse();

    $badMailchimp = $this->configureNewsletter('mailchimp', credential: 'nodatacenter', listId: 'aud123');
    expect($badMailchimp->isConfigured())->toBeFalse();

    $http = $this->fakeHttp();
    $response = $this->http->post(
        '/lapis-newsletter/subscribe',
        ['email' => 'reader@example.com', '_website' => ''],
        headers: ['Accept' => 'application/json'],
    );
    $response->assertStatus(Status::SERVICE_UNAVAILABLE);

    expect($http->posted)->toBeEmpty();
});

it('has exact English and Hungarian translation key parity', function (): void {
    $en = Yaml::parseFile(__DIR__ . '/../lang/messages.en.yml');
    $hu = Yaml::parseFile(__DIR__ . '/../lang/messages.hu.yml');

    expect(array_keys($en['newsletter']))->toBe(array_keys($hu['newsletter']));
});
