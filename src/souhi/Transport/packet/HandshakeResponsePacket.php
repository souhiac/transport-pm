<?php

declare(strict_types=1);

namespace souhi\Transport\packet;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use souhi\Transport\handler\PacketHandlerInterface;

final class HandshakeResponsePacket extends TransportPacket implements TransportBoundPacket
{
    public const NETWORK_ID = ProtocolInfo::HANDSHAKE_RESPONSE_PACKET;

    private int $version = ProtocolInfo::PROTOCOL_VERSION;
    private int $capabilities = ProtocolInfo::CAPABILITY_ENCRYPTION;
    private string $clientNonce = '';
    private string $serverNonce = '';
    private string $proof = '';

    public static function create(int $version, int $capabilities, string $clientNonce, string $serverNonce, string $proof): self
    {
        $result = new self();
        $result->version = $version;
        $result->capabilities = $capabilities;
        $result->clientNonce = $clientNonce;
        $result->serverNonce = $serverNonce;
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

    public function getServerNonce(): string
    {
        return $this->serverNonce;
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
        $out->writeByteArray($this->serverNonce);
        $out->writeByteArray($this->proof);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->version = ord($in->readByteArray(1));
        $this->capabilities = ord($in->readByteArray(1));
        $this->clientNonce = $in->readByteArray(16);
        $this->serverNonce = $in->readByteArray(16);
        $this->proof = $in->readByteArray(32);
    }

    public function handle(PacketHandlerInterface $handler, int $socketId): bool
    {
        return false;
    }
}
