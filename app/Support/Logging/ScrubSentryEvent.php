<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\UserDataBag;

/**
 * The last look at an error or a trace before it leaves for Sentry (config/sentry.php): what a
 * log line is cleaned of (secret-looking keys, phone numbers; invariant 8), and also email
 * addresses and bearer tokens in any text, the request's body and cookies, and everything about
 * the account but its id. Sentry is told what broke, never who it happened to.
 */
final class ScrubSentryEvent
{
    public const string EMAIL = '[email]';

    private const string EMAIL_IN_TEXT = '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i';

    private const string BEARER_IN_TEXT = '/\bBearer\s+[A-Za-z0-9|._~+\/=-]+/i';

    public static function beforeSend(Event $event): Event
    {
        return new self()->scrub($event);
    }

    public static function beforeSendTransaction(Event $event): Event
    {
        return new self()->scrub($event);
    }

    private function scrub(Event $event): Event
    {
        $message = $event->getMessage();

        if ($message !== null) {
            $event->setMessage($this->text($message), [], $this->text($event->getMessageFormatted() ?? $message));
        }

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue($this->text($exception->getValue()));
        }

        $event->setRequest($this->request($event->getRequest()));
        $event->setExtra($this->values($event->getExtra()));
        $event->setBreadcrumb(array_map($this->breadcrumb(...), $event->getBreadcrumbs()));

        foreach ($event->getSpans() as $span) {
            $description = $span->getDescription();

            if ($description !== null) {
                $span->setDescription($this->text($description));
            }
        }

        $user = $event->getUser();

        if ($user instanceof UserDataBag) {
            $event->setUser($user->getId() === null ? null : UserDataBag::createFromUserIdentifier($user->getId()));
        }

        return $event;
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    private function request(array $request): array
    {
        // What the resident typed (a listing's text, a number) and their cookies are not needed
        // to see what broke.
        unset($request['data'], $request['cookies']);

        /** @var array<string, mixed> */
        return $this->values($request);
    }

    private function breadcrumb(Breadcrumb $breadcrumb): Breadcrumb
    {
        $message = $breadcrumb->getMessage();

        if ($message !== null) {
            $breadcrumb = $breadcrumb->withMessage($this->text($message));
        }

        foreach ($this->values($breadcrumb->getMetadata()) as $name => $value) {
            $breadcrumb = $breadcrumb->withMetadata((string) $name, $value);
        }

        return $breadcrumb;
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $values
     * @return array<TKey, mixed>
     */
    private function values(array $values): array
    {
        $values = new RedactSensitiveData()->values($values);

        array_walk_recursive($values, function (mixed &$value): void {
            if (is_string($value)) {
                $value = $this->text($value);
            }
        });

        return $values;
    }

    private function text(string $text): string
    {
        $text = new RedactSensitiveData()->text($text);
        $text = preg_replace(self::BEARER_IN_TEXT, 'Bearer '.RedactSensitiveData::REDACTED, $text) ?? $text;

        return preg_replace(self::EMAIL_IN_TEXT, self::EMAIL, $text) ?? $text;
    }
}
