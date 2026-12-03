<?php

declare(strict_types=1);

namespace souhi\Transport\packet;

use souhi\Transport\handler\PacketHandlerInterface;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;

class ForwardPacket extends TransportPacket implements TransportBoundPacket, ServerBoundPacket
{
    public const NETWORK_ID = ProtocolInfo::FORWARD_PACKET;

    private string $payload;

    public static function create(string $payload): self
    {
        $result = new self();
        $result->payload = $payload;
        return $result;
    }

    public function getPayload(): string
    {
        return $this->payload;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        $out->writeByteArray($this->payload);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->payload = $in->readByteArray($in->getUnreadLength());
    }

    public function handle(PacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handleForward($this, $socketId);
    }
}
