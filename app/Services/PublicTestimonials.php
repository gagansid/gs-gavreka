<?php

namespace App\Services;

use App\Models\ClientProjectReview;
use App\Models\Project;
use App\Models\ProjectTranslation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Queries and formats strictly whitelisted public client testimonials.
 *
 * Privacy & isolation invariants:
 * - Only reviews with explicit buyer consent (`allow_public_display = true`) AND admin moderation approval
 *   (`is_approved_for_public = true`) on non-trashed `completed` projects are eligible.
 * - Never exposes `private_feedback`, buyer email/phone/user ID, internal client project codes/titles,
 *   or financial data. Links to a portfolio project ONLY when that portfolio project has a published
 *   translation in the active public locale.
 */
class PublicTestimonials
{
    /**
     * @return Collection<int, object>
     */
    public function featured(string $locale, int $limit = 6): Collection
    {
        try {
            $reviews = $this->baseQuery($locale)
                ->limit(max(1, min(12, $limit)))
                ->get();

            return $this->mapSafeDtos($reviews, $locale);
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * @return Collection<int, object>
     */
    public function forPortfolioProject(Project $portfolioProject, string $locale, int $limit = 3): Collection
    {
        try {
            $reviews = $this->baseQuery($locale)
                ->whereHas('project', fn (Builder $p) => $p->where('portfolio_project_id', $portfolioProject->id))
                ->limit(max(1, min(6, $limit)))
                ->get();

            return $this->mapSafeDtos($reviews, $locale);
        } catch (\Throwable) {
            return collect();
        }
    }

    private function baseQuery(string $locale): Builder
    {
        return ClientProjectReview::query()
            ->publiclyApproved()
            ->whereHas('project', function (Builder $p): void {
                $p->whereNull('deleted_at')
                    ->whereHas('status', fn (Builder $s) => $s->where('code', 'completed'));
            })
            ->with([
                'buyer:id,name',
                'project:id,portfolio_project_id',
                'project.portfolioProject.translations' => fn ($q) => $q->published()->where('locale', $locale),
            ])
            ->orderByDesc('approved_at')
            ->orderByDesc('created_at');
    }

    /**
     * @param  Collection<int, ClientProjectReview>  $reviews
     * @return Collection<int, object>
     */
    private function mapSafeDtos(Collection $reviews, string $locale): Collection
    {
        return $reviews
            ->map(function (ClientProjectReview $review) use ($locale): ?object {
                $comment = trim((string) ($review->public_comment ?? ''));
                if ($comment === '') {
                    return null;
                }

                $portfolioTranslation = $review->project?->portfolioProject?->translations?->first();
                $portfolioUrl = $portfolioTranslation instanceof ProjectTranslation && filled($portfolioTranslation->slug)
                    ? route('site.show', [$locale, 'projects', $portfolioTranslation->slug])
                    : null;

                return (object) [
                    'id' => (string) $review->id,
                    'rating' => max(1, min(5, (int) $review->overall_rating)),
                    'comment' => $comment,
                    'display_name' => $review->resolvedDisplayName(),
                    'display_role' => filled($review->display_role) ? trim((string) $review->display_role) : null,
                    'admin_reply' => filled($review->admin_reply) ? trim((string) $review->admin_reply) : null,
                    'approved_at' => $review->approved_at,
                    'portfolio_title' => $portfolioUrl !== null ? (string) $portfolioTranslation->title : null,
                    'portfolio_url' => $portfolioUrl,
                ];
            })
            ->filter()
            ->values();
    }
}
