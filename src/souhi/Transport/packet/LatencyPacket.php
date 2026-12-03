<?php

declare(strict_types=1);

namespace souhi\Transport\packet;

use souhi\Transport\handler\PacketHandlerInterface;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\LE;
use function max;

final class LatencyPacket extends TransportPacket implements TransportBoundPacket, ServerBoundPacket
{
    public const NETWORK_ID = ProtocolInfo::LATENCY_PACKET;

    private int $timestamp = 0;
    private int $upstream = -1;
    private int $downstream = -1;

    public static function createRequest(int $timestamp): self
    {
        $result = new self();
        $result->timestamp = $timestamp;
        return $result;
    }

    public function getTimestamp(): int
    {
        return $this->timestamp;
    }

    public function getUpstream(): int
    {
        return $this->upstream;
    }

    public function getDownstream(): int
    {
        return $this->downstream;
    }

    public static function createResponse(int $timestamp, int $upstream, int $downstream = -1): self
    {
        $result = self::createRequest($timestamp);
        $result->upstream = max(0, $upstream);
        $result->downstream = $downstream;
        return $result;
    }

    public function isResponse(): bool
    {
        return $this->upstream >= 0;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        LE::writeUnsignedLong($out, $this->timestamp);
        LE::writeSignedInt($out, $this->upstream);
        LE::writeSignedInt($out, $this->downstream);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->timestamp = LE::readUnsignedLong($in);
        $this->upstream = LE::readSignedInt($in);
        $this->downstream = LE::readSignedInt($in);
    }

    public function handle(PacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handleLatency($this, $socketId);
    }
}
