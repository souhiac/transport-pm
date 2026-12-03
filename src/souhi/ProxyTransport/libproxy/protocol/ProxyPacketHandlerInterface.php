<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pocketmine\network\PacketHandlingException;

interface ProxyPacketHandlerInterface
{
    /**
     * @throws PacketHandlingException
     */
    public function handleLogin(LoginPacket $packet, int $socketId): bool;

    /**
     * @throws PacketHandlingException
     */
    public function handleDisconnect(DisconnectPacket $packet, int $socketId): bool;

    /**
     * @throws PacketHandlingException
     */
    public function handleForward(ForwardPacket $packet, int $socketId): bool;

    /**
     * @throws PacketHandlingException
     */
    public function handleHandshake(HandshakePacket $packet, int $socketId): bool;

    /**
     * @throws PacketHandlingException
     */
    public function handlePing(PingPacket $packet, int $socketId): bool;

    /**
     * @throws PacketHandlingException
     */
    public function handlePong(PongPacket $packet, int $socketId): bool;

    /**
     * @throws PacketHandlingException
     */
    public function handleLatency(LatencyPacket $packet, int $socketId): bool;
}
