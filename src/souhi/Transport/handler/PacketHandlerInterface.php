<?php

declare(strict_types=1);

namespace souhi\Transport\handler;

use souhi\Transport\packet\DisconnectPacket;
use souhi\Transport\packet\ForwardPacket;
use souhi\Transport\packet\HandshakePacket;
use souhi\Transport\packet\LatencyPacket;
use souhi\Transport\packet\LoginPacket;



use pocketmine\network\PacketHandlingException;

interface PacketHandlerInterface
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
    public function handleLatency(LatencyPacket $packet, int $socketId): bool;

    /**
     * @throws PacketHandlingException
     */
}
