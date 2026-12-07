<?php

declare(strict_types=1);

namespace App\Domains\Requests\Actions;

use App\Domains\Identity\Actions\EnsurePlatformAccount;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\RealEstate\Exceptions\PlatformAccountMissing;
use App\Domains\Requests\Data\ReplyDraft;
use App\Domains\Requests\Models\RequestReply;
use App\Domains\Requests\Models\ServiceRequest;

/**
 * The sales team answers a real-estate request as the platform: the reply is the platform
 * account's, so the resident reads it under the platform's name, and the admin who wrote it is in
 * the admin log (never the text). A second answer to the same request replaces the first. The
 * text is an admin's, so the residents' text filter does not apply: sales may leave the office's
 * number.
 */
final readonly class ReplyAsPlatform
{
    public function __construct(
        private ReplyToRequest $replyToRequest,
        private UpdateReply $updateReply,
    ) {}

    public function handle(ServiceRequest $request, User $admin, string $body): RequestReply
    {
        $platform = EnsurePlatformAccount::find() ?? throw new PlatformAccountMissing;
        $draft = new ReplyDraft(trim($body), null);
        $existing = $request->replies()->where('user_id', $platform->id)->first();

        $reply = $existing instanceof RequestReply
            ? $this->updateReply->handle($existing, $draft)
            : $this->replyToRequest->handle($request, $platform, $draft);

        AdminLog::record($existing instanceof RequestReply ? 'request_answer_changed' : 'request_answered', $request, $admin);

        return $reply;
    }
}
