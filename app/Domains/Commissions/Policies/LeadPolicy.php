<?php

declare(strict_types=1);

namespace App\Domains\Commissions\Policies;

use App\Domains\Commissions\Models\Lead;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Support\AdminPermissions;

/**
 * Leads are the platform's records (invariant 2): no resident, not even the one a lead is about,
 * reads or changes one through the API. Admins see them in Filament, under its own rules.
 */
final class LeadPolicy
{
    /** العملاء المحتملين in the panel: the sales team and super admins, read only. */
    public function viewAny(User $user): bool
    {
        return $user->mayAdminister(AdminPermissions::for('ViewAny', 'Lead'));
    }

    /** A lead is written with the chat or the viewing that makes it (RecordLead), never by hand. */
    public function create(User $user): bool
    {
        return false;
    }

    public function view(?User $user, Lead $lead): bool
    {
        return false;
    }

    public function update(User $user, Lead $lead): bool
    {
        return false;
    }

    public function delete(User $user, Lead $lead): bool
    {
        return false;
    }
}
