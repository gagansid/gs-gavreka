<?php

namespace App\Jobs\System;

use App\Jobs\ManagedJob;
use App\Models\QueueChannel;

/**
 * Reusable batch-capable job supporting custom channel routing and stepped progress tracking.
 * Demonstrates and enables Bus::batch() orchestration across any QueueChannel.
 */
class ProcessBatchItemJob extends ManagedJob
{
    /**
     * @param  list<string>  $items
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $label,
        public array $items = [],
        public string $channelCode = QueueChannel::CODE_SYSTEM,
        public array $meta = [],
    ) {
        parent::__construct();
    }

    public function queueChannelCode(): string
    {
        return $this->channelCode;
    }

    public function displayTitle(): string
    {
        return $this->label;
    }

    public function safePayloadSummary(): array
    {
        return array_merge($this->meta, [
            'channel' => $this->channelCode,
            'items_count' => count($this->items),
        ]);
    }

    public function retrySpec(): ?array
    {
        return [
            'label' => $this->label,
            'items' => $this->items,
            'channel_code' => $this->channelCode,
            'meta' => $this->meta,
        ];
    }

    public static function fromRetrySpec(array $spec): ?static
    {
        if (! is_string($spec['label'] ?? null)) {
            return null;
        }

        return new static(
            label: $spec['label'],
            items: is_array($spec['items'] ?? null) ? array_values($spec['items']) : [],
            channelCode: (string) ($spec['channel_code'] ?? QueueChannel::CODE_SYSTEM),
            meta: is_array($spec['meta'] ?? null) ? $spec['meta'] : [],
        );
    }

    public function handle(): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $total = max(1, count($this->items));
        foreach (array_values($this->items) as $index => $item) {
            $this->checkCancellation();
            $this->advanceProgress(
                $index + 1,
                $total,
                __('queues.system_steps.processing_item', ['current' => $index + 1, 'total' => $total, 'item' => $item]),
            );
        }

        if ($this->items === []) {
            $this->checkCancellation();
            $this->reportProgress(100, __('queues.steps.completed'), 1, 1);
        }

        $this->setResultSummary([
            'processed_items' => count($this->items),
            'channel' => $this->channelCode,
        ]);
    }
}
