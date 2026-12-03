<?php

declare(strict_types=1);

namespace souhi\Transport\packet;

use souhi\Transport\handler\PacketHandlerInterface;


/**
 * Marker interface for packets sent from the PMMP server to the proxy.
 */
interface TransportBoundPacket extends PacketInterface
{
}
