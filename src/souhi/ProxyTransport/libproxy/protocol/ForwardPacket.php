<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;

class ForwardPacket extends ProxyPacket implements ProxyBoundPacket, ServerBoundPacket
{
    public const NETWORK_ID = ProxyProtocolInfo::FORWARD_PACKET;

    /** @var string */
    public string $payload;

    public static function create(string $payload): self
    {
        $result = new self();
        $result->payload = $payload;
        return $result;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        $out->writeByteArray($this->payload);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->payload = $in->readByteArray($in->getUnreadLength());
    }

    public function handle(ProxyPacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handleForward($this, $socketId);
    }
}
