<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;

class PongPacket extends ProxyPacket implements ServerBoundPacket
{
    public const NETWORK_ID = ProxyProtocolInfo::PONG_PACKET;

    /** @var int Timestamp echoed from PingPacket */
    public int $timestamp = 0;
    /** @var int User <-> Proxy latency in milliseconds reported by the proxy */
    public int $upstreamLatency = 0;

    public static function create(int $timestamp, int $upstreamLatency = 0): self
    {
        $result = new self();
        $result->timestamp = $timestamp;
        $result->upstreamLatency = $upstreamLatency;
        return $result;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        LE::writeUnsignedLong($out, $this->timestamp);
        LE::writeUnsignedInt($out, $this->upstreamLatency);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->timestamp = LE::readUnsignedLong($in);
        $this->upstreamLatency = LE::readUnsignedInt($in);
    }

    public function handle(ProxyPacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handlePong($this, $socketId);
    }
}
