<?php

namespace App\Services\Queue;

use RuntimeException;

/**
 * Thrown inside a ManagedJob checkpoint when an administrator requested cancellation
 * while the job was executing. Handled as a clean cancellation rather than an error.
 */
class JobCancelledException extends RuntimeException {}
