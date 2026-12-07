<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Domains\Requests\Data\ReplyDraft;

/**
 * The rules of what residents write in a request and in a reply: a length, and no phone number
 * or link (contact goes through profiles and chat).
 */
final class RequestRules
{
    public const int MIN_BODY = 10;

    public const int MAX_BODY = ReplyDraft::MAX_LENGTH;

    public const int MIN_REPLY = ReplyDraft::MIN_LENGTH;

    /**
     * @return list<mixed>
     */
    public static function body(): array
    {
        return ['string', 'min:'.self::MIN_BODY, 'max:'.self::MAX_BODY, new NoContactDetails];
    }

    /**
     * @return list<mixed>
     */
    public static function reply(): array
    {
        return ['string', 'min:'.self::MIN_REPLY, 'max:'.self::MAX_BODY, new NoContactDetails];
    }

    /**
     * @return array<string, string>
     */
    public static function attributeNames(): array
    {
        return SharedRules::attributeNames('requests.attributes');
    }
}
