<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\handler;

use souhi\ProxyTransport\libproxy\protocol\DisconnectPacket;
use souhi\ProxyTransport\libproxy\protocol\ForwardPacket;
use souhi\ProxyTransport\libproxy\protocol\LatencyPacket;
use souhi\ProxyTransport\libproxy\protocol\PongPacket;
use souhi\ProxyTransport\libproxy\ProxyServer;

/**
 * Default packet handler on the proxy thread side processing ServerBound packets received over TCP from the external proxy.
 */
class ProxyTcpPacketHandler extends ProxyPacketHandler
{
    public function __construct(
        protected ProxyServer $server
    ) {}

    public function handleForward(ForwardPacket $packet, int $socketId): bool
    {
        $this->server->handleCompressedBedrockBatch($socketId, $packet->payload);
        return true;
    }

    public function handlePong(PongPacket $packet, int $socketId): bool
    {
        $this->server->handlePong($socketId, $packet->timestamp, $packet->upstreamLatency);
        return true;
    }

    public function handleLatency(LatencyPacket $packet, int $socketId): bool
    {
        $this->server->putPacket($socketId, $packet);
        return true;
    }

    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        $this->server->closeSocket($socketId, $packet->reason, false);
        return true;
    }
}
