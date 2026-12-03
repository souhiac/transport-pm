<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\handler;

use souhi\ProxyTransport\libproxy\protocol\DisconnectPacket;
use souhi\ProxyTransport\libproxy\protocol\LoginPacket;
use souhi\ProxyTransport\libproxy\ProxyServer;

/**
 * Post-handshake TCP packet handler awaiting LoginPacket with the real player IP and port.
 */
class LoginTcpPacketHandler extends ProxyPacketHandler
{
    public function __construct(
        protected ProxyServer $server
    ) {}

    public function handleLogin(LoginPacket $packet, int $socketId): bool
    {
        $this->server->completeLogin($socketId, $packet->ip, $packet->port);
        return true;
    }

    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        $this->server->closeSocket($socketId, $packet->reason, true);
        return true;
    }
}
