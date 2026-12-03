<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

/**
 * Provides default implementations for all proxy packet handlers, returning false
 * so concrete handlers only need to override the packets they care about.
 */
trait ProxyPacketHandlerDefaultImplTrait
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

    public function handlePing(PingPacket $packet, int $socketId): bool
    {
        return false;
    }

    public function handlePong(PongPacket $packet, int $socketId): bool
    {
        return false;
    }

    public function handleLatency(LatencyPacket $packet, int $socketId): bool
    {
        return false;
    }
}
