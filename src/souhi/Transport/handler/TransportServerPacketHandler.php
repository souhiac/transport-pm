<?php

declare(strict_types=1);

namespace souhi\Transport\handler;

use pocketmine\network\PacketHandlingException;
use souhi\Transport\packet\DisconnectPacket;
use souhi\Transport\packet\ForwardPacket;
use souhi\Transport\packet\LatencyPacket;
use souhi\Transport\TransportServer;

/**
 * Default packet handler on the proxy thread side processing TransportBound packets coming from the main thread (IPC).
 */
class TransportServerPacketHandler extends PacketHandler
{
    public function __construct(
        protected TransportServer $server
    ) {}

    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        if ($this->server->getSocket($socketId) !== null) {
            try {
                $this->server->sendTransportPacket($socketId, $packet);
            } catch (PacketHandlingException) {
                // Socket may already be closed
            }
            $this->server->closeSocket($socketId, $packet->getReason(), true);
        }

        return true;
    }

    public function handleForward(ForwardPacket $packet, int $socketId): bool
    {
        $this->server->sendTransportPacket($socketId, $packet);
        return true;
    }

    public function handleLatency(LatencyPacket $packet, int $socketId): bool
    {
        $this->server->sendTransportPacket($socketId, $packet);
        return true;
    }
}
