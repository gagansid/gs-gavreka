<?php

namespace App\Models;

use App\Services\TrashedSlugs;
use Illuminate\Validation\ValidationException;

class Page extends BusinessModel
{
    /** Pages whose layout and links are built into the site; they cannot be deleted. */
    public const SYSTEM_CODES = ['about', 'privacy', 'terms', 'refund'];

    /** Legal pages displayed in the site footer and invoice/payment policy links for gateway KYC readiness. */
    public const LEGAL_CODES = ['privacy', 'terms', 'refund'];

    protected static function booted(): void
    {
        static::deleting(function (self $page) {
            if (in_array($page->getOriginal('code'), self::SYSTEM_CODES, true)) {
                throw ValidationException::withMessages(['record' => __('workflow.page_system')]);
            }
            if ($page->isForceDeleting()) {
                foreach ($page->translations()->withTrashed()->get() as $translation) {
                    $translation->forceDelete();
                }
            }
        });
        static::updating(function (self $page) {
            if (in_array($page->getOriginal('code'), self::SYSTEM_CODES, true) && $page->isDirty('code')) {
                throw ValidationException::withMessages(['code' => __('workflow.page_system')]);
            }
        });
        static::restoring(function (self $page) {
            foreach ($page->translations as $translation) {
                $translation->resettingForRestore = true;
                $translation->fill(['publication_status_id' => PublicationStatus::where('code', 'draft')->value('id'), 'scheduled_at' => null, 'published_at' => null]);
                TrashedSlugs::reclaimForParentRestore($translation);
                $translation->save();
                TrashedSlugs::audit($translation);
                $translation->resettingForRestore = false;
            }
        });
        static::deleted(function (self $page) {
            if (! $page->isForceDeleting()) {
                TrashedSlugs::releaseFor($page);
            }
        });
    }

    public function translations()
    {
        return $this->hasMany(PageTranslation::class);
    }

    public function getIsSystemAttribute(): bool
    {
        return in_array($this->code, self::SYSTEM_CODES, true);
    }
}
