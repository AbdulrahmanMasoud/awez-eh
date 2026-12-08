<?php

declare(strict_types=1);

namespace App\Domains\Identity\Support;

use App\Domains\Identity\Enums\AdminRole;

/**
 * The admin permissions and what each role starts with. Names follow Filament Shield's
 * convention (`Affix:Subject`, PascalCase), so its role screen lists the same keys; a test keeps
 * this list equal to Shield's catalogue. `super_admin` holds every permission explicitly: no
 * gate shortcut, which would also open the API (DECISIONS 86).
 */
final class AdminPermissions
{
    /** Reference data: a list, a record, create, edit and reorder. Nothing is ever deleted (DECISIONS 42). */
    private const array REFERENCE_DATA_ABILITIES = ['ViewAny', 'View', 'Create', 'Update', 'Reorder'];

    private const array REFERENCE_DATA = ['City', 'District', 'Trade', 'PlaceCategory'];

    private const array USER_ABILITIES = ['ViewAny', 'View', 'Suspend', 'Reactivate', 'UpdateRoles', 'RevealPhone', 'ConfirmPhone'];

    private const array ROLE_ABILITIES = ['ViewAny', 'View', 'Create', 'Update', 'Delete'];

    /**
     * Properties in the panel: the list and a property's page, creating a brokered one (sales),
     * approving and rejecting (moderators; rejecting covers taking down), recording an agreement
     * (sales), and seeing a brokered property's owner number (sales).
     */
    private const array PROPERTY_ABILITIES = ['ViewAny', 'View', 'Create', 'Approve', 'Reject', 'MarkBrokered', 'RevealOwnerPhone'];

    /**
     * Craftsmen in the panel: the list and a profile's page, approving and rejecting profiles
     * (rejecting covers taking down), and deciding verification requests, which covers opening the
     * ID images (moderators).
     */
    private const array PROVIDER_ABILITIES = ['ViewAny', 'View', 'Approve', 'Reject', 'Verify'];

    /**
     * Places in the panel: the list and a place's page, entering and correcting a place nobody
     * owns yet with its hours, items and offers (data entry), approving and rejecting (moderators;
     * rejecting covers taking down).
     */
    private const array PLACE_ABILITIES = ['ViewAny', 'View', 'Create', 'Update', 'Approve', 'Reject'];

    /** Claims of places (طلبات الملكية): the list, a claim's page, and deciding it, which covers opening its proof. */
    private const array PLACE_CLAIM_ABILITIES = ['ViewAny', 'View', 'Decide'];

    /**
     * Used items in the panel: the list and an item's page, approving and rejecting (moderators;
     * rejecting covers taking down). Admins never write a resident's item.
     */
    private const array USED_ITEM_ABILITIES = ['ViewAny', 'View', 'Approve', 'Reject'];

    /**
     * Requests in the panel (الطلبات): the list and a request's page, closing one with a reason,
     * and running its matching again, wider (moderators). The sales team sees the real-estate
     * requests only (`ViewRealEstate`) and answers them as the platform (`AnswerAsPlatform`).
     */
    private const array REQUEST_ABILITIES = ['ViewAny', 'View', 'Close', 'Rematch', 'AnswerAsPlatform', 'ViewRealEstate'];

    /** Agreements, through the property's page: listed, opened, recorded; never edited or deleted. */
    private const array AGREEMENT_ABILITIES = ['ViewAny', 'View', 'Create'];

    /**
     * Bookings in the panel (الحجوزات): the list and a booking's page with its timeline. The
     * sales team sees the viewings of brokered properties only (`ViewBrokered`), answers and ends
     * them as the platform (`RunBrokered`) and may see the resident's number to arrange the
     * viewing (`RevealResidentPhone`, logged each time).
     */
    private const array BOOKING_ABILITIES = ['ViewAny', 'View', 'ViewBrokered', 'RunBrokered', 'RevealResidentPhone'];

    /** العملاء المحتملين: the leads, read only. They are never written or changed in the panel. */
    private const array LEAD_ABILITIES = ['ViewAny'];

    /** التقييمات: the list of reviews, and hiding or restoring one with a reason. */
    private const array REVIEW_ABILITIES = ['ViewAny', 'Hide'];

    /** إعدادات التقييمات: how long a review may be written and edited, and what earns a badge (ReviewsSettings, page ReviewSettings). */
    public const string REVIEW_SETTINGS = 'View:ReviewSettings';

    /** إعدادات الحجوزات: booking hours, limits and when an unanswered booking is declined (BookingsSettings, page BookingSettings). */
    public const string BOOKING_SETTINGS = 'View:BookingSettings';

    /** المستعجل: the urgent requests with their rounds and offers, read only (page UrgentRequests). */
    public const string URGENT_REQUESTS = 'View:UrgentRequests';

    /** إعدادات المستعجل: availability, rounds, the answer window and limits (UrgentSettings, page UrgentRequestSettings). */
    public const string URGENT_SETTINGS = 'View:UrgentRequestSettings';

    /** إعدادات الدخول: the ways to sign in and how numbers are confirmed (SignInSettings, page SignInSettingsPage, step 4.5). */
    public const string SIGN_IN_SETTINGS = 'View:SignInSettingsPage';

    /** المراجعة: the queue of everything waiting for review. */
    public const string REVIEW_QUEUE = 'View:ReviewQueue';

    /** إعدادات العقارات: the limits on residents' listings (RealEstateSettings, page PropertySettings). */
    public const string REAL_ESTATE_SETTINGS = 'View:PropertySettings';

    /** إعدادات الأماكن: the limit on a place's active offers (PlaceSettings, page PlaceSettings). */
    public const string PLACE_SETTINGS = 'View:PlaceSettings';

    /** إعدادات المستعمل: the limits on residents' items and what may not be sold (MarketplaceSettings, page MarketplaceSettings). */
    public const string MARKETPLACE_SETTINGS = 'View:MarketplaceSettings';

    /** إعدادات الطلبات: how long a request stays open, its limits and the matching distance (RequestsSettings, page RequestSettings). */
    public const string REQUEST_SETTINGS = 'View:RequestSettings';

    /**
     * البلاغات: what residents reported, and deciding it (dismiss, or act through the item's own
     * Action). Suspending the account behind an item still needs `Suspend:User`.
     */
    public const string REPORTS = 'View:Reports';

    /** إعدادات البلاغات: the daily limit on reports and when reports hide a request or a reply (ModerationSettings, page ReportSettings). */
    public const string REPORT_SETTINGS = 'View:ReportSettings';

    public const string ACTIVITY_LOG = 'View:ActivityLog';

    /** اللي الناس دورت عليه: what residents searched for and did not find (page SearchedTerms). */
    public const string SEARCHED_TERMS = 'View:SearchedTerms';

    /** إعدادات الصور: limits on photos and uploads (MediaSettings). */
    public const string IMAGE_SETTINGS = 'View:ImageSettings';

    /**
     * Opening the scanned documents of brokerage agreements (signed URLs, each one logged). A
     * custom permission in Shield's config until the agreements' own screen comes (step 2.2).
     * Sales holds it by default: they bring the deals the agreements cover (DECISIONS 106).
     */
    public const string AGREEMENT_DOCUMENTS = 'ViewDocuments:PropertyAgreement';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            ...self::referenceData(),
            ...self::of('User', self::USER_ABILITIES),
            ...self::of('Role', self::ROLE_ABILITIES),
            ...self::of('Property', self::PROPERTY_ABILITIES),
            ...self::of('PropertyAgreement', self::AGREEMENT_ABILITIES),
            ...self::of('Provider', self::PROVIDER_ABILITIES),
            ...self::of('Place', self::PLACE_ABILITIES),
            ...self::of('PlaceClaim', self::PLACE_CLAIM_ABILITIES),
            ...self::of('UsedItem', self::USED_ITEM_ABILITIES),
            ...self::of('ServiceRequest', self::REQUEST_ABILITIES),
            ...self::of('Booking', self::BOOKING_ABILITIES),
            ...self::of('Lead', self::LEAD_ABILITIES),
            ...self::of('Review', self::REVIEW_ABILITIES),
            self::ACTIVITY_LOG,
            self::IMAGE_SETTINGS,
            self::AGREEMENT_DOCUMENTS,
            self::REVIEW_QUEUE,
            self::REAL_ESTATE_SETTINGS,
            self::PLACE_SETTINGS,
            self::MARKETPLACE_SETTINGS,
            self::REQUEST_SETTINGS,
            self::SEARCHED_TERMS,
            self::REPORTS,
            self::REPORT_SETTINGS,
            self::BOOKING_SETTINGS,
            self::REVIEW_SETTINGS,
            self::URGENT_REQUESTS,
            self::URGENT_SETTINGS,
            self::SIGN_IN_SETTINGS,
        ];
    }

    /**
     * What a role is given when it is seeded. Admins may change it on the roles screen; seeding
     * again adds what is missing and takes nothing away.
     *
     * @return list<string>
     */
    public static function defaultsFor(AdminRole $role): array
    {
        return match ($role) {
            AdminRole::SuperAdmin => self::all(),
            AdminRole::Moderator => [
                ...self::of('User', ['ViewAny', 'View', 'Suspend', 'Reactivate', 'RevealPhone', 'ConfirmPhone']),
                ...self::of('Property', ['ViewAny', 'View', 'Approve', 'Reject']),
                ...self::of('Provider', self::PROVIDER_ABILITIES),
                ...self::of('Place', ['ViewAny', 'View', 'Approve', 'Reject']),
                ...self::of('PlaceClaim', self::PLACE_CLAIM_ABILITIES),
                ...self::of('UsedItem', self::USED_ITEM_ABILITIES),
                // Requests are not reviewed before they show: moderators close the abusive ones.
                ...self::of('ServiceRequest', ['ViewAny', 'View', 'Close', 'Rematch']),
                // A dispute over a booking reaches a moderator: they read it, with its timeline.
                ...self::of('Booking', ['ViewAny', 'View']),
                // Reviews show without anyone reading them first: moderators hide the abusive ones.
                ...self::of('Review', self::REVIEW_ABILITIES),
                self::REVIEW_QUEUE,
                self::REPORTS,
                // Where urgent requests fail tells which craftsmen to bring in and verify.
                self::URGENT_REQUESTS,
            ],
            AdminRole::DataEntry => [
                ...self::referenceData(),
                ...self::of('Provider', ['ViewAny', 'View']),
                ...self::of('Place', ['ViewAny', 'View', 'Create', 'Update']),
                ...self::of('UsedItem', ['ViewAny', 'View']),
                // What people look for and do not find tells data entry what to add next.
                self::SEARCHED_TERMS,
            ],
            AdminRole::Sales => [
                ...self::of('User', ['ViewAny', 'View']),
                ...self::of('Property', ['ViewAny', 'View', 'Create', 'MarkBrokered', 'RevealOwnerPhone']),
                ...self::of('PropertyAgreement', self::AGREEMENT_ABILITIES),
                self::AGREEMENT_DOCUMENTS,
                // Real-estate requests are commission opportunities: sales reads and answers them.
                ...self::of('ServiceRequest', ['ViewRealEstate', 'AnswerAsPlatform']),
                // Viewings of brokered properties are theirs to run, and the leads are what they follow.
                ...self::of('Booking', ['ViewBrokered', 'RunBrokered', 'RevealResidentPhone']),
                ...self::of('Lead', self::LEAD_ABILITIES),
            ],
        };
    }

    public static function for(string $ability, string $subject): string
    {
        return "{$ability}:{$subject}";
    }

    /**
     * @return list<string>
     */
    private static function referenceData(): array
    {
        return array_merge(...array_map(
            fn (string $subject): array => self::of($subject, self::REFERENCE_DATA_ABILITIES),
            self::REFERENCE_DATA,
        ));
    }

    /**
     * @param  list<string>  $abilities
     * @return list<string>
     */
    private static function of(string $subject, array $abilities): array
    {
        return array_map(fn (string $ability): string => self::for($ability, $subject), $abilities);
    }
}
