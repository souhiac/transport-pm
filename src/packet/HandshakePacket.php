<?php

declare(strict_types=1);

namespace souhi\Transport\packet;

use souhi\Transport\handler\PacketHandlerInterface;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;

class HandshakePacket extends TransportPacket implements ServerBoundPacket
{
    public const NETWORK_ID = ProtocolInfo::HANDSHAKE_PACKET;

    private int $version = ProtocolInfo::PROTOCOL_VERSION;
    private int $capabilities = ProtocolInfo::CAPABILITY_ENCRYPTION;
    private string $clientNonce = '';
    private string $proof = '';

    public static function create(int $version, int $capabilities, string $clientNonce, string $proof): self
    {
        $result = new self();
        $result->version = $version;
        $result->capabilities = $capabilities;
        $result->clientNonce = $clientNonce;
        $result->proof = $proof;
        return $result;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getCapabilities(): int
    {
        return $this->capabilities;
    }

    public function getClientNonce(): string
    {
        return $this->clientNonce;
    }

    public function getProof(): string
    {
        return $this->proof;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        $out->writeByteArray(pack('C', $this->version));
        $out->writeByteArray(pack('C', $this->capabilities));
        $out->writeByteArray($this->clientNonce);
        $out->writeByteArray($this->proof);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->version = ord($in->readByteArray(1));
        $this->capabilities = ord($in->readByteArray(1));
        $this->clientNonce = $in->readByteArray(16);
        $this->proof = $in->readByteArray(32);
    }

    public function handle(PacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handleHandshake($this, $socketId);
    }
}
