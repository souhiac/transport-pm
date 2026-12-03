<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;

class PingPacket extends ProxyPacket implements ProxyBoundPacket
{
    public const NETWORK_ID = ProxyProtocolInfo::PING_PACKET;

    /** @var int */
    public int $timestamp = 0;

    public static function create(int $timestamp): self
    {
        $result = new self();
        $result->timestamp = $timestamp;
        return $result;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        LE::writeUnsignedLong($out, $this->timestamp);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->timestamp = LE::readUnsignedLong($in);
    }

    public function handle(ProxyPacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handlePing($this, $socketId);
    }
}
