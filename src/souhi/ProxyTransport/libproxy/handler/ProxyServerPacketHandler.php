<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\handler;

use pocketmine\network\PacketHandlingException;
use souhi\ProxyTransport\libproxy\protocol\DisconnectPacket;
use souhi\ProxyTransport\libproxy\protocol\ForwardPacket;
use souhi\ProxyTransport\libproxy\protocol\PingPacket;
use souhi\ProxyTransport\libproxy\ProxyServer;

/**
 * Default packet handler on the proxy thread side processing ProxyBound packets coming from the main thread (IPC).
 */
class ProxyServerPacketHandler extends ProxyPacketHandler
{
    public function __construct(
        protected ProxyServer $server
    ) {}

    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool
    {
        if ($this->server->getSocket($socketId) !== null) {
            try {
                $this->server->sendProxyPacket($socketId, $packet);
            } catch (PacketHandlingException) {
                // Socket may already be closed
            }
            $this->server->closeSocket($socketId, $packet->reason, true);
        }

        return true;
    }

    public function handleForward(ForwardPacket $packet, int $socketId): bool
    {
        $this->server->sendProxyPacket($socketId, $packet);
        return true;
    }

    public function handlePing(PingPacket $packet, int $socketId): bool
    {
        $this->server->sendProxyPacket($socketId, $packet);
        return true;
    }
}
