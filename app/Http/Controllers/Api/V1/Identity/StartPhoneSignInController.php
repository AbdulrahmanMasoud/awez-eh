<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Domains\Identity\Actions\StartPhoneSignIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Identity\StartPhoneSignInRequest;
use App\Http\Resources\V1\Identity\PhoneChallengeResource;

/**
 * @group Sign-in
 */
final class StartPhoneSignInController extends Controller
{
    /**
     * Start signing in with a phone number
     *
     * For a number with an account or not: whether it has one is not told. Answers what the app
     * does next. With `method` `code`, ask for a code of `length` digits (the platform's static
     * code until WhatsApp is set up) and send it to `auth/phone/verify`. With `method` `whatsapp`,
     * open `link` (a chat with our number and a ready message with a one-time code; it must be
     * sent from this number), then poll `GET auth/phone/challenges/{challenge_id}` until it
     * answers the token. A new start replaces an open one. Limits: 3 starts per number in 10
     * minutes and 10 a day, 20 per address an hour.
     *
     * @unauthenticated
     *
     * @response 201 scenario="a code to type" {"data": {"method": "code", "expires_at": "2026-12-15T18:10:00Z", "length": 6}}
     * @response 201 scenario="on WhatsApp" {"data": {"method": "whatsapp", "expires_at": "2026-12-15T18:10:00Z", "link": "https://wa.me/201000000000?text=%D9%83%D9%88%D8%AF%20%D8%AF%D8%AE%D9%88%D9%84%20%D8%B9%D8%A7%D9%88%D8%B2%20%D8%A5%D9%8A%D9%87%3A%20483920", "challenge_id": "019b2a6e-1c4d-7e2f-9a3b-4c5d6e7f8a90"}}
     * @response 403 scenario="sign_in_method_disabled" {"message": "طريقة الدخول هذه متوقفة الآن. جرّب طريقة أخرى.", "code": "sign_in_method_disabled", "errors": {}}
     * @response 403 scenario="phone_not_allowed" {"message": "هذا الرقم غير مسموح له بالدخول الآن.", "code": "phone_not_allowed", "errors": {}}
     * @response 409 scenario="phone_confirmation_unavailable" {"message": "تأكيد الأرقام متوقف الآن. حاول مرة أخرى لاحقًا.", "code": "phone_confirmation_unavailable", "errors": {}}
     * @response 429 scenario="too_many_attempts" {"message": "محاولات كثيرة لتأكيد الرقم. حاول مرة أخرى بعد قليل.", "code": "too_many_attempts", "errors": {}}
     */
    public function __invoke(StartPhoneSignInRequest $request, StartPhoneSignIn $startPhoneSignIn): PhoneChallengeResource
    {
        return new PhoneChallengeResource($startPhoneSignIn->handle($request->phone(), $request->ipAddress()));
    }
}
