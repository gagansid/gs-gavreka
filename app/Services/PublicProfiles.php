<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * A contributor profile is public only for an active account with at least one published article or
 * project (as author or project member) in the requested locale. Anything else is a 404 and is shown
 * as plain text, so profile URLs cannot be used to enumerate accounts.
 */
class PublicProfiles
{
    public static function scope(Builder $users, string $locale): Builder
    {
        $published = fn ($translations) => $translations->published()->where('locale', $locale);

        return $users->where('is_active', true)->notBuyer()->where(fn ($q) => $q
            ->whereHas('authoredPosts.translations', $published)
            ->orWhereHas('authoredProjects.translations', $published)
            ->orWhereHas('memberProjects.translations', $published));
    }

    /** @return array<int, string> ids among $ids whose profile page is available */
    public static function available(iterable $ids, string $locale): array
    {
        $ids = collect($ids)->filter()->unique()->values();

        return $ids->isEmpty() ? [] : self::scope(User::query()->whereKey($ids->all()), $locale)->pluck('id')->map(fn ($id) => (string) $id)->all();
    }
}
