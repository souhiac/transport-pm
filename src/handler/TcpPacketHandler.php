<?php

declare(strict_types=1);

namespace souhi\Transport\handler;

use souhi\Transport\packet\DisconnectPacket;
use souhi\Transport\packet\ForwardPacket;
use souhi\Transport\packet\LatencyPacket;
use souhi\Transport\TransportServer;

/**
 * Default packet handler on the proxy thread side processing ServerBound packets received over TCP from the external proxy.
 */
class TcpPacketHandler extends PacketHandler
{
    public function __construct(
        protected TransportServer $server
    ) {}

    public function handleForward(ForwardPacket $packet, int $socketId): bool
    {
        $this->server->handleGameBatch($socketId, $packet->getPayload());
        return true;
    }

    public function handleLatency(LatencyPacket $packet, int $socketId): bool
    {
        if (!$packet->isResponse()) {
            return false;
        }

        $this->server->completeLatencyCheck($socketId, $packet);
        return true;
    }


    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        $this->server->closeSocket($socketId, $packet->getReason(), false);
        return true;
    }
}
