<?php

declare(strict_types=1);

namespace App\Domains\Web\Actions;

use App\Domains\Web\Data\SharePage;
use App\Domains\Web\Data\ShareRedirect;
use App\Domains\Web\Enums\ShareKind;
use App\Domains\Web\Support\PublishedListings;
use App\Domains\Web\Support\ShareLinks;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

/**
 * What a share page answers: the page drawn here, or, while `awez.web.redirect_share_pages` is
 * on, the listing's address on the website, which draws it with its own preview tags. Nothing
 * when the listing is not published, either way: a redirect would tell that it exists.
 */
final readonly class OpenShared
{
    public function __construct(private DescribeShared $describeShared) {}

    public function handle(ShareKind $kind, string $id): SharePage|ShareRedirect|null
    {
        if (! Config::boolean('awez.web.redirect_share_pages')) {
            return $this->describeShared->handle($kind, $id);
        }

        // PostgreSQL refuses a key that is not a UUID: such an address is simply not found.
        if (! Str::isUuid($id) || ! PublishedListings::has($kind, $id)) {
            return null;
        }

        return new ShareRedirect(ShareLinks::inApp($kind, Str::lower($id)));
    }
}
