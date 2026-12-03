<?php

declare(strict_types=1);

namespace souhi\Transport\handler;

use souhi\Transport\packet\DisconnectPacket;
use souhi\Transport\packet\ForwardPacket;
use souhi\Transport\packet\HandshakePacket;
use souhi\Transport\packet\LatencyPacket;
use souhi\Transport\packet\LoginPacket;



/**
 * Provides default implementations for all transport packet handlers, returning false
 * so concrete handlers only need to override the packets they care about.
 */
trait PacketHandlerDefaultImplTrait
{
    public function handleLogin(LoginPacket $packet, int $socketId): bool
    {
        return false;
    }

    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        return false;
    }

    public function handleForward(ForwardPacket $packet, int $socketId): bool
    {
        return false;
    }

    public function handleHandshake(HandshakePacket $packet, int $socketId): bool
    {
        return false;
    }

    public function handleLatency(LatencyPacket $packet, int $socketId): bool
    {
        return false;
    }

}
