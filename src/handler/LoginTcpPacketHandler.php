<?php

declare(strict_types=1);

namespace souhi\Transport\handler;

use souhi\Transport\packet\DisconnectPacket;
use souhi\Transport\packet\LoginPacket;
use souhi\Transport\TransportServer;

/**
 * Post-handshake TCP packet handler awaiting LoginPacket with the real player IP and port.
 */
class LoginTcpPacketHandler extends PacketHandler
{
    public function __construct(
        protected TransportServer $server
    ) {}

    public function handleLogin(LoginPacket $packet, int $socketId): bool
    {
        $this->server->completeLogin($socketId, $packet);
        return true;
    }

    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        $this->server->closeSocket($socketId, $packet->getReason(), true);
        return true;
    }
}
