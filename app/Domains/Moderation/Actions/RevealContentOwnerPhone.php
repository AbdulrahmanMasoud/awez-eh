<?php

declare(strict_types=1);

namespace App\Domains\Moderation\Actions;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminLog;
use App\Domains\Moderation\Contracts\ModeratedContent;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Model;

/**
 * An admin looks at the full number of the account behind moderated content (a craftsman, a
 * place's owner, a used item's seller). The log says who, when and on which record, never the
 * number. Real estate keeps its own Action: a brokered property's number is its agreement's.
 */
final readonly class RevealContentOwnerPhone
{
    public const string EVENT = 'phone_revealed';

    public function handle(Model&ModeratedContent $content, User $admin): ?PhoneNumber
    {
        AdminLog::record(self::EVENT, $content, $admin);

        return $content->contentOwner()?->phone;
    }
}
