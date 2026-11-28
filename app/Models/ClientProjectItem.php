<?php

namespace App\Models;

use App\Services\ClientProjectWorkflow;
use App\Support\Money;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ClientProjectItem extends BusinessModel
{
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'unit_price' => 'integer',
            'subtotal' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            $project = $item->project()->withTrashed()->first();
            if (! $project) {
                throw ValidationException::withMessages(['client_project_id' => __('client.project_not_found')]);
            }

            if ($user = Auth::user()) {
                abort_unless(Gate::forUser($user)->allows('manageFinancials', $project), 403);
            }

            $qty = (float) ($item->quantity ?? 1);
            $unitPrice = (int) ($item->unit_price ?? 0);

            if ($qty <= 0) {
                throw ValidationException::withMessages(['quantity' => __('validation.gt.numeric', ['attribute' => __('client.item_qty'), 'value' => 0])]);
            }
            if ($unitPrice < 0) {
                throw ValidationException::withMessages(['unit_price' => __('validation.min.numeric', ['attribute' => __('client.item_unit_price'), 'min' => 0])]);
            }

            $item->unit_price = $unitPrice;
            $item->subtotal = Money::calculateSubtotal($qty, $unitPrice);
        });

        static::deleting(function (self $item): void {
            if ($item->isForceDeleting()) {
                return;
            }
            $project = $item->project()->withTrashed()->first();
            if ($project && ($user = Auth::user())) {
                abort_unless(Gate::forUser($user)->allows('manageFinancials', $project), 403);
            }
        });

        $recalc = static function (self $item): void {
            $project = $item->project()->first();
            if ($project && ! $project->trashed()) {
                app(ClientProjectWorkflow::class)->recalculateAmounts($project);
            }
        };

        static::saved($recalc);
        static::deleted(static function (self $item): void {
            $project = $item->project()->first();
            if ($project && ! $project->trashed()) {
                $hasRemaining = $project->items()->exists();
                app(ClientProjectWorkflow::class)->recalculateAmounts($project, $hasRemaining ? null : 0);
            }
        });
        static::restored($recalc);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }
}
