<?php

declare(strict_types=1);

namespace souhi\Transport;

use Closure;

/**
 * Small, explicit event-loop boundary for the dedicated transport thread.
 * The callback keeps socket ownership in TransportServer while exposing a
 * stable runOnce() abstraction for tests and future timer implementations.
 */
final class TransportEventLoop
{
    /** @param Closure(): void $runner */
    public function __construct(private Closure $runner)
    {
    }

    public function runOnce(): void
    {
        ($this->runner)();
    }
}
