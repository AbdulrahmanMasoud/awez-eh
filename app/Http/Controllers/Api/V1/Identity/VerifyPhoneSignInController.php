<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Domains\Identity\Actions\VerifyPhoneSignIn;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Identity\VerifyPhoneSignInRequest;
use App\Http\Resources\V1\Identity\SignInResource;

/**
 * @group Sign-in
 */
final class VerifyPhoneSignInController extends Controller
{
    /**
     * Sign in with a phone number and its code
     *
     * Finishes a sign-in started with `method` `code`. The account is the one whose confirmed
     * number this is (Google linked or not), else a new one with the number already confirmed
     * (201). Signing in again under the same `device_name` replaces that device's token. Five
     * wrong codes end the sign-in.
     *
     * @unauthenticated
     *
     * @response 201 scenario="a new account" {"data": {"token": "1|q8Zt3vN0bYk2cW5rT7uE9iO1pA4sD6fG8hJ0kL2m", "user": {"id": "019abf3c-7d2e-7a41-9c5b-2f8e1d6a4b30", "name": "مستخدم عاوز إيه", "email": null, "phone": "+201012345678", "phone_verified_at": "2026-12-15T18:01:00Z", "needs_phone": false, "avatar_url": null, "locale": "ar", "district_id": null, "is_advertiser": false, "is_provider": false, "unread_notifications": 0, "created_at": "2026-12-15T18:01:00Z"}, "needs_phone": false}}
     * @response 403 scenario="account_suspended" {"message": "هذا الحساب موقوف. تواصل معنا لو تظن أن هذا خطأ.", "code": "account_suspended", "errors": {}}
     * @response 403 scenario="sign_in_method_disabled" {"message": "طريقة الدخول هذه متوقفة الآن. جرّب طريقة أخرى.", "code": "sign_in_method_disabled", "errors": {}}
     * @response 409 scenario="phone_confirmation_unavailable" {"message": "تأكيد الأرقام متوقف الآن. حاول مرة أخرى لاحقًا.", "code": "phone_confirmation_unavailable", "errors": {}}
     * @response 422 scenario="verification_code_invalid" {"message": "كود التأكيد غير صحيح.", "code": "verification_code_invalid", "errors": {}}
     * @response 422 scenario="verification_code_expired" {"message": "انتهت صلاحية كود التأكيد. اطلب كودًا جديدًا.", "code": "verification_code_expired", "errors": {}}
     */
    public function __invoke(VerifyPhoneSignInRequest $request, VerifyPhoneSignIn $verifyPhoneSignIn): SignInResource
    {
        return new SignInResource($verifyPhoneSignIn->handle(
            $request->phone(),
            $request->string('code')->toString(),
            $request->string('device_name')->toString(),
        ));
    }
}
