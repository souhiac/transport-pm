<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;

class LatencyPacket extends ProxyPacket implements ServerBoundPacket
{
    public const NETWORK_ID = ProxyProtocolInfo::LATENCY_PACKET;

    /** @var int User <-> Proxy latency in milliseconds */
    public int $upstream = 0;
    /** @var int Proxy <-> Server latency in milliseconds */
    public int $downstream = 0;

    public static function create(int $upstream, int $downstream): self
    {
        $result = new self();
        $result->upstream = $upstream;
        $result->downstream = $downstream;
        return $result;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        LE::writeUnsignedInt($out, $this->upstream);
        LE::writeUnsignedInt($out, $this->downstream);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->upstream = LE::readUnsignedInt($in);
        $this->downstream = LE::readUnsignedInt($in);
    }

    public function handle(ProxyPacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handleLatency($this, $socketId);
    }
}
