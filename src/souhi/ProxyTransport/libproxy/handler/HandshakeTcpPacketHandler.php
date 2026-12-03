<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\handler;

use souhi\ProxyTransport\libproxy\protocol\DisconnectPacket;
use souhi\ProxyTransport\libproxy\protocol\HandshakePacket;
use souhi\ProxyTransport\libproxy\ProxyServer;

/**
 * Initial TCP packet handler for newly accepted sockets awaiting HandshakePacket authentication.
 */
class HandshakeTcpPacketHandler extends ProxyPacketHandler
{
    public function __construct(
        protected ProxyServer $server
    ) {}

    public function handleHandshake(HandshakePacket $packet, int $socketId): bool
    {
        $this->server->verifyHandshake($socketId, $packet->key);
        return true;
    }

    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        $this->server->closeSocket($socketId, $packet->reason, true);
        return true;
    }
}
