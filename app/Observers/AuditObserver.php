<?php

namespace App\Observers;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;

class AuditObserver
{
    public function creating(Model $m): void
    {
        $m->created_by = Auth::id();
        $m->updated_by = Auth::id();
    }

    public function updating(Model $m): void
    {
        $m->updated_by = Auth::id();
    }

    public function deleting(Model $m): void
    {
        $m->auditBeforeDelete = array_merge(['deleted_at' => null, 'deleted_by' => null], $m->getAttributes());
        if (! $m->isForceDeleting()) {
            $m->deleted_by = Auth::id();
            $m->saveQuietly();
        }
    }

    public function restoring(Model $m): void
    {
        $m->auditBeforeRestore = $m->getAttributes();
        $m->deleted_by = null;
    }

    public function created(Model $m): void
    {
        $this->record($m, 'created', [], $m->getAttributes(), array_keys($m->getAttributes()));
    }

    public function updated(Model $m): void
    {
        $changes = array_diff_key($m->getChanges(), array_flip(['updated_at', 'updated_by']));
        if ($changes) {
            $this->record($m, 'updated', $m->getRawOriginal(), $m->getAttributes(), array_keys($changes));
        }
    }

    public function deleted(Model $m): void
    {
        $this->record($m, $m->isForceDeleting() ? 'force_deleted' : 'deleted', $m->auditBeforeDelete, $m->isForceDeleting() ? [] : $m->getAttributes(), $m->isForceDeleting() ? array_keys($m->auditBeforeDelete) : ['deleted_at', 'deleted_by']);
    }

    public function restored(Model $m): void
    {
        $changed = ['deleted_at', 'deleted_by'];
        if (array_key_exists('publication_status_id', $m->getAttributes())) {
            $changed[] = 'publication_status_id';
        }
        if (array_key_exists('client_project_status_id', $m->getAttributes())) {
            $changed[] = 'client_project_status_id';
        }
        $this->record($m, 'restored', $m->auditBeforeRestore, $m->getAttributes(), $changed);
    }

    private function record(Model $m, string $event, array $old, array $new, array $changed): void
    {
        $sanitize = function (array $values) use ($m) {
            foreach ($values as $key => &$value) {
                if (preg_match('/password|token|secret|recovery|two_factor|server_key|client_key|api_key|private_key|extra_config|retry_spec|ip_address/i', (string) $key) || ($m instanceof Setting && $key === 'value' && $m->is_secret)) {
                    $value = '[REDACTED]';
                } elseif ($m instanceof Setting && $key === 'value' && $value !== null) {
                    try {
                        $value = json_decode(Crypt::decryptString($value), true, 512, JSON_THROW_ON_ERROR);
                    } catch (\Throwable) {
                        $value = '[UNAVAILABLE]';
                    }
                }
            }

            return $values;
        };
        $logger = activity('gavreka')->performedOn($m)->event($event)->withProperties(['old' => $sanitize($old), 'attributes' => $sanitize($new), 'changed_fields' => $changed, 'locale' => $m->locale, 'actor_name' => Auth::user()?->name ?? 'System']);
        if (Auth::user()) {
            $logger->causedBy(Auth::user());
        }$logger->log(class_basename($m).': '.$event);
    }
}
