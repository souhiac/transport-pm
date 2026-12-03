<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

/**
 * Marker interface for packets sent from the proxy to the PMMP server.
 */
interface ServerBoundPacket extends Packet
{
}
