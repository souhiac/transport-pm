<?php

declare(strict_types=1);

namespace souhi\Transport\packet;

use pmmp\encoding\BE;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use souhi\Transport\handler\PacketHandlerInterface;
use function strlen;

class LoginPacket extends TransportPacket implements ServerBoundPacket
{
    public const NETWORK_ID = ProtocolInfo::LOGIN_PACKET;

    private string $ip;
    private int $port;
    private int $protocol;
    private string $xuid;
    private string $username;
    private string $compressedClientData;

    public static function create(
        string $ip,
        int $port,
        int $protocol,
        string $xuid,
        string $username,
        string $compressedClientData
    ): self
    {
        $result = new self();
        $result->ip = $ip;
        $result->port = $port;
        $result->protocol = $protocol;
        $result->xuid = $xuid;
        $result->username = $username;
        $result->compressedClientData = $compressedClientData;
        return $result;
    }

    public function getIp(): string
    {
        return $this->ip;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    public function getProtocol(): int
    {
        return $this->protocol;
    }

    public function getXuid(): string
    {
        return $this->xuid;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function getCompressedClientData(): string
    {
        return $this->compressedClientData;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        BE::writeUnsignedShort($out, strlen($this->ip));
        $out->writeByteArray($this->ip);
        BE::writeUnsignedShort($out, $this->port);
        BE::writeUnsignedInt($out, $this->protocol);
        $out->writeByteArray(chr(1));

        BE::writeUnsignedShort($out, strlen($this->xuid));
        $out->writeByteArray($this->xuid);
        BE::writeUnsignedShort($out, strlen($this->username));
        $out->writeByteArray($this->username);
        BE::writeUnsignedInt($out, strlen($this->compressedClientData));
        $out->writeByteArray($this->compressedClientData);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->ip = $in->readByteArray(BE::readUnsignedShort($in));
        $this->port = BE::readUnsignedShort($in);
        $this->protocol = BE::readUnsignedInt($in);
        $metadataVersion = ord($in->readByteArray(1));
        if ($metadataVersion !== 1) {
            throw new PacketDecodeException('Unsupported LoginPacket metadata version: ' . $metadataVersion);
        }
        $this->xuid = $in->readByteArray(BE::readUnsignedShort($in));
        $this->username = $in->readByteArray(BE::readUnsignedShort($in));
        $this->compressedClientData = $in->readByteArray(BE::readUnsignedInt($in));
    }

    public function handle(PacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handleLogin($this, $socketId);
    }
}
