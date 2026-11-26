<?php

namespace App\Services;

use App\Models\ClientChecklistItem;
use App\Models\ClientMilestone;
use App\Models\ClientProject;

/**
 * K10: Objective automatic progress percentage calculator.
 *
 * Uses weighted milestone completion when active milestones sum to exactly 100% weight;
 * otherwise falls back to completed_items / total_items ratio.
 */
class ClientProgressCalculator
{
    /**
     * @return array{
     *     percent: int,
     *     mode: string,
     *     total_weight: int,
     *     total_items: int,
     *     completed_items: int,
     *     buyer_verified_items: int,
     *     needs_revision_items: int,
     *     awaiting_buyer_check_items: int,
     *     unassigned_items_count: int,
     *     milestones: list<array{
     *         id: string,
     *         title: string,
     *         weight_percent: int|null,
     *         status_code: string,
     *         status_label: string,
     *         status_color: string,
     *         total_items: int,
     *         completed_items: int,
     *         buyer_verified_items: int,
     *         needs_revision_items: int,
     *         percent: int
     *     }>
     * }
     */
    public function summary(ClientProject $project): array
    {
        $milestones = $project->relationLoaded('milestones')
            ? $project->milestones
            : $project->milestones()->with(['status', 'assignee'])->get();

        $items = $project->relationLoaded('checklistItems')
            ? $project->checklistItems
            : $project->checklistItems()->get();

        $totalItems = $items->count();
        $completedItems = $items->where('is_completed', true)->count();
        $buyerVerifiedItems = $items->filter(fn (ClientChecklistItem $i): bool => $i->isVerifiedByBuyer())->count();
        $needsRevisionItems = $items->filter(fn (ClientChecklistItem $i): bool => $i->needsRevision())->count();
        $awaitingBuyerCheckItems = $items->filter(fn (ClientChecklistItem $i): bool => $i->isAwaitingBuyerCheck())->count();
        $unassignedItemsCount = $items->whereNull('client_milestone_id')->count();

        $itemsByMilestone = $items->groupBy(fn (ClientChecklistItem $item): string => (string) ($item->client_milestone_id ?? ''));

        $totalWeight = (int) $milestones->sum(fn (ClientMilestone $m): int => (int) ($m->weight_percent ?? 0));
        $weightedMode = $milestones->isNotEmpty() && $totalWeight === 100;

        $weightedSum = 0.0;
        $milestoneBreakdown = [];

        foreach ($milestones as $milestone) {
            $mItems = $itemsByMilestone->get($milestone->id, collect());
            $mTotal = $mItems->count();
            $mCompleted = $mItems->where('is_completed', true)->count();
            $mVerified = $mItems->filter(fn (ClientChecklistItem $i): bool => $i->isVerifiedByBuyer())->count();
            $mNeedsRevision = $mItems->filter(fn (ClientChecklistItem $i): bool => $i->needsRevision())->count();

            $statusCode = (string) ($milestone->status?->code ?? 'pending');
            if ($mTotal > 0) {
                $ratio = $mCompleted / $mTotal;
            } else {
                $ratio = $statusCode === 'approved' ? 1.0 : 0.0;
            }

            $mPercent = max(0, min(100, (int) round($ratio * 100)));
            if ($weightedMode) {
                $weightedSum += ((int) ($milestone->weight_percent ?? 0)) * $ratio;
            }

            $milestoneBreakdown[] = [
                'id' => $milestone->id,
                'title' => $milestone->title,
                'weight_percent' => $milestone->weight_percent,
                'status_code' => $statusCode,
                'status_label' => $milestone->status?->label ?? $statusCode,
                'status_color' => $milestone->status?->color ?? 'gray',
                'total_items' => $mTotal,
                'completed_items' => $mCompleted,
                'buyer_verified_items' => $mVerified,
                'needs_revision_items' => $mNeedsRevision,
                'percent' => $mPercent,
            ];
        }

        if ($weightedMode) {
            $percent = max(0, min(100, (int) round($weightedSum)));
        } else {
            $percent = $totalItems > 0
                ? max(0, min(100, (int) round(($completedItems / $totalItems) * 100)))
                : 0;
        }

        return [
            'percent' => $percent,
            'mode' => $weightedMode ? 'weighted' : 'checklist',
            'total_weight' => $totalWeight,
            'total_items' => $totalItems,
            'completed_items' => $completedItems,
            'buyer_verified_items' => $buyerVerifiedItems,
            'needs_revision_items' => $needsRevisionItems,
            'awaiting_buyer_check_items' => $awaitingBuyerCheckItems,
            'unassigned_items_count' => $unassignedItemsCount,
            'milestones' => $milestoneBreakdown,
        ];
    }
}
