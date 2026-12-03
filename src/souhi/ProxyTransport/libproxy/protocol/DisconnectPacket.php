<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;

class DisconnectPacket extends ProxyPacket implements ProxyBoundPacket, ServerBoundPacket
{
    public const NETWORK_ID = ProxyProtocolInfo::DISCONNECT_PACKET;

    /** @var string */
    public string $reason;

    public static function create(string $reason): self
    {
        $result = new self();
        $result->reason = $reason;
        return $result;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        $out->writeByteArray($this->reason);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->reason = $in->readByteArray($in->getUnreadLength());
    }

    public function handle(ProxyPacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handleDisconnect($this, $socketId);
    }
}
