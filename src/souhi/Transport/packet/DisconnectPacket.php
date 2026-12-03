<?php

declare(strict_types=1);

namespace souhi\Transport\packet;

use souhi\Transport\handler\PacketHandlerInterface;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;

class DisconnectPacket extends TransportPacket implements TransportBoundPacket, ServerBoundPacket
{
    public const NETWORK_ID = ProtocolInfo::DISCONNECT_PACKET;

    private string $reason;

    public static function create(string $reason): self
    {
        $result = new self();
        $result->reason = $reason;
        return $result;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        $out->writeByteArray($this->reason);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->reason = $in->readByteArray($in->getUnreadLength());
    }

    public function handle(PacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handleDisconnect($this, $socketId);
    }
}
