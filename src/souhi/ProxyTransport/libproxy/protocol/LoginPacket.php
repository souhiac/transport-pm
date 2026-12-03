<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pmmp\encoding\BE;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;

class LoginPacket extends ProxyPacket implements ServerBoundPacket
{
    public const NETWORK_ID = ProxyProtocolInfo::LOGIN_PACKET;

    /** @var string */
    public string $ip;
    /** @var int */
    public int $port;

    public static function create(string $ip, int $port): self
    {
        $result = new self();
        $result->ip = $ip;
        $result->port = $port;
        return $result;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        ProxyPacketSerializer::putIp($out, $this->ip);
        BE::writeUnsignedShort($out, $this->port);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->ip = ProxyPacketSerializer::getIp($in);
        $this->port = BE::readUnsignedShort($in);
    }

    public function handle(ProxyPacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handleLogin($this, $socketId);
    }
}
