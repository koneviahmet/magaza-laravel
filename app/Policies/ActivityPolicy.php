<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Support\Auth\Permissions;
use Spatie\Activitylog\Models\Activity;

/** Aktivite kaydı salt okunurdur. */
class ActivityPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can(Permissions::ViewActivity->value);
    }

    public function view(User $actor, Activity $activity): bool
    {
        return $actor->can(Permissions::ViewActivity->value);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, Activity $activity): bool
    {
        return false;
    }

    public function delete(User $actor, Activity $activity): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
