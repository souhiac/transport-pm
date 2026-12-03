<?php

declare(strict_types=1);

namespace souhi\Transport\handler;

use pocketmine\network\PacketHandlingException;
use souhi\Transport\packet\DisconnectPacket;
use souhi\Transport\packet\ForwardPacket;
use souhi\Transport\packet\LatencyPacket;
use souhi\Transport\packet\LoginPacket;
use souhi\Transport\NetworkInterface;

/**
 * Default packet handler on the PMMP server side (main thread) processing ServerBound packets.
 */
class ServerPacketHandler extends PacketHandler
{
    public function __construct(
        protected NetworkInterface $interface
    ) {}

    public function handleLogin(LoginPacket $packet, int $socketId): bool
    {
        if ($this->interface->getSession($socketId) !== null) {
            throw new PacketHandlingException('Socket with id (' . $socketId . ') already has a session.');
        }

        $this->interface->createSession(
            $socketId,
            $packet->getIp(),
            $packet->getPort(),
            $packet->getProtocol(),
            $packet->getXuid(),
            $packet->getUsername(),
            $packet->getCompressedClientData()
        );
        return true;
    }

    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        if ($this->interface->getSession($socketId) !== null) {
            $this->interface->close($socketId, $packet->getReason(), true);
        }

        return true;
    }

    public function handleForward(ForwardPacket $packet, int $socketId): bool
    {
        if (($session = $this->interface->getSession($socketId)) === null || !$session->isConnected()) {
            return true; // might be data arriving from the client after the server has closed the connection
        }

        $this->interface->handleForwardedPayload($session, $packet->getPayload());
        return true;
    }

    public function handleLatency(LatencyPacket $packet, int $socketId): bool
    {
        $session = $this->interface->getSession($socketId);
        if ($session !== null) {
            NetworkInterface::handleRawLatency($session, $packet->getUpstream(), $packet->getDownstream());
        }

        return true;
    }
}
