<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Domains\Identity\Actions\StartPhoneVerification;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Identity\StartPhoneVerificationRequest;
use App\Http\Resources\V1\Identity\PhoneChallengeResource;

/**
 * @group Account
 */
final class StartPhoneVerificationController extends Controller
{
    /**
     * Start confirming a mobile number
     *
     * Answers what the app does next. With `method` `whatsapp`, open `link`: it starts a WhatsApp chat
     * with our number and a ready message holding a one-time code. The resident presses send, we
     * confirm the number the message came from and answer in the chat, and the app polls `GET me`
     * until `needs_phone` is false. With `method` `code` (development), ask for a code of `length`
     * digits and send it to `me/phone/confirm`.
     * A new start replaces an open one. Limits: 3 starts per number in 10 minutes and 10 a day,
     * 5 per account an hour, 20 per address an hour.
     *
     * @response 201 scenario="whatsapp" {"data": {"method": "whatsapp", "expires_at": "2026-11-25T18:40:00Z", "link": "https://wa.me/201000000000?text=%D9%83%D9%88%D8%AF%20%D8%AA%D8%A3%D9%83%D9%8A%D8%AF%20%D8%B9%D8%A7%D9%88%D8%B2%20%D8%A5%D9%8A%D9%87%3A%20482913"}}
     * @response 201 scenario="code" {"data": {"method": "code", "expires_at": "2026-11-25T18:40:00Z", "length": 6}}
     * @response 409 scenario="phone_taken" {"message": "هذا الرقم مؤكَّد على حساب آخر.", "code": "phone_taken", "errors": {}}
     * @response 422 scenario="invalid_phone_number" {"message": "رقم الموبايل غير صحيح. اكتب رقمًا مصريًا مثل 01012345678.", "code": "invalid_phone_number", "errors": {}}
     * @response 429 scenario="too_many_attempts" {"message": "محاولات كثيرة لتأكيد الرقم. حاول مرة أخرى بعد قليل.", "code": "too_many_attempts", "errors": {}}
     */
    public function __invoke(StartPhoneVerificationRequest $request, StartPhoneVerification $startPhoneVerification): PhoneChallengeResource
    {
        return new PhoneChallengeResource($startPhoneVerification->handle($request->account(), $request->phone(), $request->ipAddress()));
    }
}
