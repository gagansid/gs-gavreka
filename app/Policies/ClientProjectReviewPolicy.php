<?php

namespace App\Policies;

use App\Models\ClientProject;
use App\Models\ClientProjectReview;
use App\Models\User;

/**
 * Authorization policy for buyer project reviews:
 * - Viewing follows client_reviews.view + ownership vs client_reviews.view_all.
 * - Replying requires client_reviews.reply + access to the project.
 * - Moderating/unlocking requires client_reviews.moderate + access to the project.
 * - Buyer submissions go strictly through ClientReviewService::submitByBuyer + accessAsBuyer.
 */
class ClientProjectReviewPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_reviews.view');
    }

    public function view(User $user, ClientProjectReview $review): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->can('client_reviews.view_all')) {
            return true;
        }

        return $this->isProjectAssignee($user, $review);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ClientProjectReview $review): bool
    {
        return false;
    }

    public function delete(User $user, ClientProjectReview $review): bool
    {
        return false;
    }

    public function restore(User $user, ClientProjectReview $review): bool
    {
        return false;
    }

    public function forceDelete(User $user, ClientProjectReview $review): bool
    {
        return false;
    }

    public function reply(User $user, ClientProjectReview $review): bool
    {
        return $this->view($user, $review) && $user->can('client_reviews.reply');
    }

    public function moderate(User $user, ClientProjectReview $review): bool
    {
        return $this->view($user, $review) && $user->can('client_reviews.moderate');
    }

    private function isProjectAssignee(User $user, ClientProjectReview $review): bool
    {
        $project = $review->project;

        return $project instanceof ClientProject && $project->isAssignedTo($user);
    }
}
