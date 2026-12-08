<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Domains\Identity\Actions\ClaimPhoneSignIn;
use App\Domains\Identity\Data\SignedIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Identity\ShowPhoneSignInChallengeRequest;
use App\Http\Resources\V1\Identity\PhoneSignInPendingResource;
use App\Http\Resources\V1\Identity\SignInResource;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @group Sign-in
 */
final class ShowPhoneSignInChallengeController extends Controller
{
    /**
     * Wait for a WhatsApp sign-in
     *
     * Poll every few seconds after opening the WhatsApp link: 202 while the message has not
     * arrived, then the device's token, once only (201 for a new account). After that, or once
     * the challenge expired, `verification_code_expired`.
     *
     * @unauthenticated
     *
     * @urlParam challenge string required The `challenge_id` the start answered. Example: 019b2a6e-1c4d-7e2f-9a3b-4c5d6e7f8a90
     *
     * @response 202 scenario="waiting" {"data": {"status": "pending", "expires_at": "2026-12-15T18:10:00Z"}}
     * @response 201 scenario="signed in, a new account" {"data": {"token": "1|q8Zt3vN0bYk2cW5rT7uE9iO1pA4sD6fG8hJ0kL2m", "user": {"id": "019abf3c-7d2e-7a41-9c5b-2f8e1d6a4b30", "name": "مستخدم عاوز إيه", "email": null, "phone": "+201012345678", "phone_verified_at": "2026-12-15T18:01:00Z", "needs_phone": false, "avatar_url": null, "locale": "ar", "district_id": null, "is_advertiser": false, "is_provider": false, "unread_notifications": 0, "created_at": "2026-12-15T18:01:00Z"}, "needs_phone": false}}
     * @response 422 scenario="verification_code_expired" {"message": "انتهت صلاحية كود التأكيد. اطلب كودًا جديدًا.", "code": "verification_code_expired", "errors": {}}
     * @response 404 scenario="not_found" {"message": "لم نجد ما تبحث عنه.", "code": "not_found", "errors": {}}
     */
    public function __invoke(ShowPhoneSignInChallengeRequest $request, string $challenge, ClaimPhoneSignIn $claimPhoneSignIn): JsonResource
    {
        $outcome = $claimPhoneSignIn->handle($challenge, $request->string('device_name')->toString());

        return $outcome instanceof SignedIn ? new SignInResource($outcome) : new PhoneSignInPendingResource($outcome);
    }
}
