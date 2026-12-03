<?php

declare(strict_types=1);

namespace souhi\Transport\handler;

use souhi\Transport\handler\PacketHandlerDefaultImplTrait;
use souhi\Transport\handler\PacketHandlerInterface;

/**
 * Handlers are attached to NetworkInterface or TransportServer to handle packets received from the other side.
 * A handler is mutable and may be replaced at any time via setHandler().
 */
abstract class PacketHandler implements PacketHandlerInterface
{
    use PacketHandlerDefaultImplTrait;

    public function setUp(): void
    {
    }
}
