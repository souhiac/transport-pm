<?php

declare(strict_types=1);

namespace souhi\Transport\packet;

use souhi\Transport\handler\PacketHandlerInterface;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\PacketHandlingException;

interface PacketInterface
{
    public function pid(): int;

    public function getName(): string;

    /**
     * @throws PacketDecodeException
     */
    public function decode(ByteBufferReader $in): void;

    public function encode(ByteBufferWriter $out): void;

    /**
     * Performs handling for this packet using the supplied handler.
     *
     * @return bool true if the packet was handled successfully, false if not.
     * @throws PacketHandlingException
     */
    public function handle(PacketHandlerInterface $handler, int $socketId): bool;
}
