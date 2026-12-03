<?php

declare(strict_types=1);

namespace souhi\Transport\handler;

use souhi\Transport\packet\DisconnectPacket;
use souhi\Transport\packet\HandshakePacket;
use souhi\Transport\TransportServer;
use souhi\Transport\security\TransportHandshake;

/**
 * Initial TCP packet handler for newly accepted sockets awaiting HandshakePacket authentication.
 */
class HandshakeTcpPacketHandler extends PacketHandler
{
    public function __construct(
        protected TransportServer $server
    ) {}

    public function handleHandshake(HandshakePacket $packet, int $socketId): bool
    {
        if (!$this->isValidHandshake($packet)) {
            $this->server->rejectHandshake($socketId);
            return true;
        }

        $this->server->completeHandshake($socketId, $packet);
        return true;
    }

    private function isValidHandshake(HandshakePacket $packet): bool
    {
        $handshake = $this->server->getHandshake();

        return $handshake->isSupportedVersion($packet->getVersion())
            && $handshake->supportsEncryption($packet->getCapabilities())
            && $handshake->hasValidClientNonce($packet->getClientNonce())
            && $handshake->hasValidProof($packet);
    }

    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        $this->server->closeSocket($socketId, $packet->getReason(), true);
        return true;
    }
}
