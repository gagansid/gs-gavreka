@php
    /** @var \App\Models\QueueJobRun $record */
    $record = $getRecord();
    $itemsText = $record->total_items !== null && $record->total_items > 0
        ? number_format($record->processed_items).'/'.number_format($record->total_items)
        : null;
    $stepText = $record->current_step ?: ($record->status?->label ?? null);
@endphp

<div class="gv-queue-progress-cell">
    <x-ui.progress-bar
        :percent="$record->progress_percent"
        :tone="$record->progressTone()"
        :step="$stepText"
        :items="$itemsText"
        :animated="$record->isProcessing() || $record->isRetrying()"
        size="sm"
    />
</div>
