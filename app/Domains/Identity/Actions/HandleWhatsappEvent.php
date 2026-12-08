<?php

declare(strict_types=1);

namespace App\Domains\Identity\Actions;

use App\Domains\Identity\Contracts\WhatsappClient;
use App\Domains\Identity\Enums\PhonePurpose;
use App\Domains\Identity\Enums\PhoneVerificationDriver;
use App\Domains\Identity\Enums\WhatsappOutcome;
use App\Domains\Identity\Models\PhoneVerification;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Models\WhatsappEvent;
use App\Domains\Identity\Support\PhoneCodeHasher;
use App\Domains\Identity\Support\WhatsappCode;
use App\Exceptions\InvalidPhoneNumber;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads one stored WhatsApp message (step 4.3b): a code that matches an open confirmation makes
 * the sender's number the account's, and one that matches a sign-in (step 4.5) readies the
 * sender's account for the app's poll; anything else gets its reason. Then one reply. Running it
 * again changes nothing and sends nothing (invariant 7): the outcome is written once, and the
 * reply is claimed on the row before it is sent.
 */
final readonly class HandleWhatsappEvent
{
    /** WhatsApp lets us answer freely for 24 hours after the resident's message. */
    private const int SERVICE_WINDOW_HOURS = 24;

    private const int WRONG_CODES_WINDOW_MINUTES = 60;

    public function __construct(
        private WhatsappClient $whatsapp,
        private WhatsappCode $codes,
        private PhoneCodeHasher $hasher,
        private Config $config,
        private FindOrCreatePhoneAccount $accounts,
    ) {}

    public function handle(string $eventId): ?WhatsappOutcome
    {
        $outcome = DB::transaction(function () use ($eventId): ?WhatsappOutcome {
            $event = WhatsappEvent::query()->whereKey($eventId)->lockForUpdate()->first();

            if (! $event instanceof WhatsappEvent) {
                return null;
            }

            if ($event->outcome instanceof WhatsappOutcome) {
                return $event->outcome;
            }

            $outcome = $this->read($event);
            $event->forceFill(['processed_at' => Date::now(), 'outcome' => $outcome])->save();

            return $outcome;
        });

        if ($outcome instanceof WhatsappOutcome) {
            $this->reply($eventId, $outcome);
        }

        return $outcome;
    }

    private function read(WhatsappEvent $event): WhatsappOutcome
    {
        $code = $this->codes->find($event->text() ?? '');

        if ($code === null) {
            return WhatsappOutcome::Other;
        }

        $sender = $this->senderOf($event);

        if (! $sender instanceof PhoneNumber) {
            return WhatsappOutcome::UnsupportedNumber;
        }

        $now = CarbonImmutable::instance(Date::now());

        if ($this->wrongCodesOf($event, $now) >= $this->config->integer('awez.whatsapp.wrong_codes_per_hour')) {
            return WhatsappOutcome::TooManyAttempts;
        }

        $verification = PhoneVerification::query()
            ->open($now)
            ->where('driver', PhoneVerificationDriver::WhatsappInbound)
            ->where('code_hash', $this->hasher->hash($code))
            ->where('attempts', '<', $this->config->integer('awez.phone_verification.max_attempts'))
            ->latest('id')
            ->lockForUpdate()
            ->first();
        if (! $verification instanceof PhoneVerification) {
            return WhatsappOutcome::CodeUnknown;
        }

        if ($verification->purpose === PhonePurpose::SignIn) {
            return $this->signIn($verification, $sender, $now);
        }

        $user = $verification->user;

        if (! $user instanceof User || ! $user->isActive()) {
            return WhatsappOutcome::CodeUnknown;
        }

        // The app asked for one number and another sent the code: the code was passed on.
        if ($verification->phone instanceof PhoneNumber && ! $verification->phone->equals($sender)) {
            $verification->increment('attempts');

            return WhatsappOutcome::SenderMismatch;
        }

        if (User::query()->where('phone', $sender->e164())->whereKeyNot($user->getKey())->exists()) {
            return WhatsappOutcome::PhoneTaken;
        }

        try {
            // A savepoint: the unique index is the last guard, and its refusal must not end the transaction.
            DB::transaction(function () use ($verification, $user, $sender, $now): void {
                $verification->forceFill(['phone' => $sender, 'confirmed_at' => $now])->save();
                $user->forceFill(['phone' => $sender, 'phone_verified_at' => $now])->save();
            });
        } catch (UniqueConstraintViolationException) {
            return WhatsappOutcome::PhoneTaken;
        }

        return WhatsappOutcome::Confirmed;
    }

    /**
     * A sign-in (step 4.5): the code must come from the number it was asked for, then that number's
     * account, or a new one, is the one the app's poll signs in. A suspended account learns nothing.
     */
    private function signIn(PhoneVerification $verification, PhoneNumber $sender, CarbonImmutable $now): WhatsappOutcome
    {
        if (! $verification->phone instanceof PhoneNumber || ! $verification->phone->equals($sender)) {
            $verification->increment('attempts');

            return WhatsappOutcome::SenderMismatch;
        }

        $existing = User::query()->where('phone', $sender->e164())->first();

        if ($existing instanceof User && ! $existing->isActive()) {
            return WhatsappOutcome::CodeUnknown;
        }

        [$user] = $this->accounts->handle($sender, $now);
        $verification->forceFill(['user_id' => $user->getKey(), 'confirmed_at' => $now])->save();

        return WhatsappOutcome::Confirmed;
    }

    /** The sender as an Egyptian mobile, or nothing: residents' numbers are nothing else. */
    private function senderOf(WhatsappEvent $event): ?PhoneNumber
    {
        try {
            return PhoneNumber::from('+'.$event->sender);
        } catch (InvalidPhoneNumber) {
            return null;
        }
    }

    private function wrongCodesOf(WhatsappEvent $event, CarbonImmutable $now): int
    {
        return WhatsappEvent::query()
            ->where('sender', $event->sender)
            ->whereKeyNot($event->id)
            ->where('received_at', '>', $now->subMinutes(self::WRONG_CODES_WINDOW_MINUTES))
            ->whereIn('outcome', array_filter(WhatsappOutcome::cases(), fn (WhatsappOutcome $outcome): bool => $outcome->isWrongCode()))
            ->count();
    }

    /**
     * One reply per message, and for the automatic kinds one a day per number. The row is
     * claimed first; a send that fails gives the claim back for the job's next try.
     */
    private function reply(string $eventId, WhatsappOutcome $outcome): void
    {
        $event = WhatsappEvent::query()->find($eventId);
        $now = CarbonImmutable::instance(Date::now());

        if (! $event instanceof WhatsappEvent || $event->replied_at !== null || $event->received_at->lessThanOrEqualTo($now->subHours(self::SERVICE_WINDOW_HOURS))) {
            return;
        }

        // Only an Egyptian mobile is answered: nobody else can be a resident.
        $to = $this->senderOf($event);

        if (! $to instanceof PhoneNumber || ($outcome->repliesOncePerDay() && $this->answeredToday($event, $now))) {
            return;
        }

        if (WhatsappEvent::query()->whereKey($eventId)->whereNull('replied_at')->update(['replied_at' => $now]) !== 1) {
            return;
        }

        // In the account's language when the number is one we know.
        $locale = User::query()->where('phone', $to->e164())->first()?->locale->value;

        try {
            $this->whatsapp->sendText($to, (string) __("identity.whatsapp.replies.{$outcome->value}", [], $locale));
        } catch (Throwable $exception) {
            WhatsappEvent::query()->whereKey($eventId)->update(['replied_at' => null]);

            throw $exception;
        }
    }

    private function answeredToday(WhatsappEvent $event, CarbonImmutable $now): bool
    {
        return WhatsappEvent::query()
            ->where('sender', $event->sender)
            ->whereKeyNot($event->id)
            ->where('replied_at', '>', $now->subHours(self::SERVICE_WINDOW_HOURS))
            ->whereIn('outcome', array_filter(WhatsappOutcome::cases(), fn (WhatsappOutcome $outcome): bool => $outcome->repliesOncePerDay()))
            ->exists();
    }
}
