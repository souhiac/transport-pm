<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\handler;

use pocketmine\network\PacketHandlingException;
use souhi\ProxyTransport\libproxy\protocol\DisconnectPacket;
use souhi\ProxyTransport\libproxy\protocol\ForwardPacket;
use souhi\ProxyTransport\libproxy\protocol\LatencyPacket;
use souhi\ProxyTransport\libproxy\protocol\LoginPacket;
use souhi\ProxyTransport\libproxy\ProxyNetworkInterface;

/**
 * Default packet handler on the PMMP server side (main thread) processing ServerBound packets.
 */
class ServerPacketHandler extends ProxyPacketHandler
{
    public function __construct(
        protected ProxyNetworkInterface $interface
    ) {}

    public function handleLogin(LoginPacket $packet, int $socketId): bool
    {
        if ($this->interface->getSession($socketId) !== null) {
            throw new PacketHandlingException('Socket with id (' . $socketId . ') already has a session.');
        }

        $this->interface->createSession($socketId, $packet->ip, $packet->port);
        return true;
    }

    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        if ($this->interface->getSession($socketId) !== null) {
            $this->interface->close($socketId, $packet->reason, true);
        }

        return true;
    }

    public function handleForward(ForwardPacket $packet, int $socketId): bool
    {
        if (($session = $this->interface->getSession($socketId)) === null || !$session->isConnected()) {
            return true; // might be data arriving from the client after the server has closed the connection
        }

        $this->interface->handleForwardedPayload($session, $packet->payload);
        return true;
    }

    public function handleLatency(LatencyPacket $packet, int $socketId): bool
    {
        $session = $this->interface->getSession($socketId);
        if ($session !== null) {
            ProxyNetworkInterface::handleRawLatency($session, $packet->upstream, $packet->downstream);
        }

        return true;
    }
}
