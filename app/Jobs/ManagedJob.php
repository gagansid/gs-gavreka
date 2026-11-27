<?php

namespace App\Jobs;

use App\Jobs\Concerns\TracksQueueProgress;
use App\Models\QueueChannel;
use App\Services\Queue\QueueTracker;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Base class for managed Gavreka background jobs with channel routing,
 * real-time progress reporting, cancellation checkpoints, and safe retry specs.
 */
abstract class ManagedJob implements ShouldQueue
{
    use Batchable;
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TracksQueueProgress;

    public ?int $tries = null;

    public ?int $timeout = null;

    public function __construct()
    {
        $this->initializeQueueTracking();
    }

    /**
     * Backoff schedule sourced from the job's QueueChannel master record.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        try {
            $channel = app(QueueTracker::class)->resolveChannel($this->queueChannelCode(), $this->queue);
            if ($channel instanceof QueueChannel) {
                return $channel->normalizedBackoff();
            }
        } catch (\Throwable) {
            // Fallback below.
        }

        return [10, 60, 300];
    }
}
