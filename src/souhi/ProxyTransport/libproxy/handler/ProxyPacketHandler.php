<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\handler;

use souhi\ProxyTransport\libproxy\protocol\ProxyPacketHandlerDefaultImplTrait;
use souhi\ProxyTransport\libproxy\protocol\ProxyPacketHandlerInterface;

/**
 * Handlers are attached to ProxyNetworkInterface or ProxyServer to handle packets received from the other side.
 * A handler is mutable and may be replaced at any time via setHandler().
 */
abstract class ProxyPacketHandler implements ProxyPacketHandlerInterface
{
    use ProxyPacketHandlerDefaultImplTrait;

    public function setUp(): void
    {
    }
}
