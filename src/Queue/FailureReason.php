<?php

declare(strict_types=1);

namespace App\Queue;

enum FailureReason: string
{
    /** The job can never succeed (bad payload, unknown type): retrying would only waste time. */
    case Permanent = 'permanent';
    /** The job kept failing until it ran out of attempts. */
    case Exhausted = 'exhausted';
    /** No handler is registered for the job type. */
    case UnknownType = 'unknown_type';
}
