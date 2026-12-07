<?php

declare(strict_types=1);

use App\Support\Logging\RedactSensitiveData;
use App\Support\Logging\ScrubSentryEvent;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\UserDataBag;

it('sends what broke and nothing of who it happened to', function (): void {
    $event = Event::createEvent();
    $event->setMessage('Could not tell 01012345678 (salma@example.com) with Bearer 12|abcDEF123456');
    $event->setExceptions([new ExceptionDataBag(new RuntimeException('No reply to +201112345678 from owner@awez.test'))]);
    $event->setRequest([
        'url' => 'https://api.awez.test/api/v1/me/phone',
        'method' => 'POST',
        'query_string' => 'email=salma@example.com',
        'headers' => ['Authorization' => ['Bearer 12|secret'], 'Accept-Language' => ['ar'], 'X-Request-Id' => ['abc-123']],
        'cookies' => ['awez_session' => 'cookie-value'],
        'data' => ['phone' => '01012345678', 'code' => '482913'],
    ]);
    $event->setExtra(['code' => '482913', 'note' => 'call 01012345678', 'deep' => ['access_token' => 'EAAG-secret', 'reply' => 'to a@b.co']]);
    $event->setBreadcrumb([
        new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'log', 'Confirmed 01012345678', ['token' => 'abc', 'email' => 'x@y.org', 'count' => 3]),
    ]);
    $event->setUser(UserDataBag::createFromArray(['id' => '0199-user', 'email' => 'salma@example.com', 'username' => 'Salma', 'ip_address' => '41.33.10.2']));

    $scrubbed = ScrubSentryEvent::beforeSend($event);
    $sent = json_encode([
        $scrubbed->getMessage(), $scrubbed->getMessageFormatted(), $scrubbed->getExceptions()[0]->getValue(), $scrubbed->getRequest(),
        $scrubbed->getExtra(), $scrubbed->getBreadcrumbs()[0]->getMessage(), $scrubbed->getBreadcrumbs()[0]->getMetadata(),
        $scrubbed->getUser()?->getEmail(), $scrubbed->getUser()?->getUsername(), $scrubbed->getUser()?->getIpAddress(),
    ], JSON_THROW_ON_ERROR);

    expect($sent)
        ->not->toContain('01012345678')->not->toContain('201112345678')
        ->not->toContain('salma@example.com')->not->toContain('owner@awez.test')->not->toContain('a@b.co')->not->toContain('x@y.org')
        ->not->toContain('12|abcDEF123456')->not->toContain('12|secret')->not->toContain('EAAG-secret')
        ->not->toContain('482913')->not->toContain('cookie-value')->not->toContain('Salma')->not->toContain('41.33.10.2');

    // What is needed to find the bug is still there.
    expect($scrubbed->getRequest())->toHaveKeys(['url', 'method', 'headers'])->not->toHaveKeys(['data', 'cookies'])
        ->and($scrubbed->getRequest()['url'])->toBe('https://api.awez.test/api/v1/me/phone')
        ->and($scrubbed->getRequest()['headers'])->toMatchArray(['Authorization' => RedactSensitiveData::REDACTED, 'Accept-Language' => ['ar'], 'X-Request-Id' => ['abc-123']])
        ->and($scrubbed->getMessage())->toContain('Could not tell')->toContain(ScrubSentryEvent::EMAIL)
        ->and($scrubbed->getExceptions()[0]->getValue())->toStartWith('No reply to ')
        ->and($scrubbed->getBreadcrumbs()[0]->getMetadata()['count'])->toBe(3)
        ->and($scrubbed->getUser()?->getId())->toBe('0199-user');
});

it('scrubs a trace the same way, and leaves an event with nothing personal as it is', function (): void {
    $event = Event::createTransaction();
    $event->setRequest(['url' => 'https://api.awez.test/api/v1/properties', 'data' => ['title' => 'شقة']]);

    $scrubbed = ScrubSentryEvent::beforeSendTransaction($event);

    expect($scrubbed->getRequest())->toBe(['url' => 'https://api.awez.test/api/v1/properties'])
        ->and($scrubbed->getUser())->toBeNull()
        ->and($scrubbed->getMessage())->toBeNull();
});

it('is what the Sentry configuration calls, and Sentry stays off without a DSN', function (): void {
    $config = require __DIR__.'/../../../../config/sentry.php';

    // Text, so `config:cache` can store it.
    expect($config['before_send'])->toBe(ScrubSentryEvent::class.'::beforeSend')
        ->and($config['before_send_transaction'])->toBe(ScrubSentryEvent::class.'::beforeSendTransaction')
        ->and(var_export($config, true))->toBeString()
        ->and($config['dsn'])->toBeNull()
        ->and($config['send_default_pii'])->toBeFalse()
        ->and($config['max_request_body_size'])->toBe('never')
        ->and($config['breadcrumbs']['sql_bindings'])->toBeFalse()
        ->and($config['tracing']['sql_bindings'])->toBeFalse()
        ->and(is_callable($config['before_send']))->toBeTrue();
});
