<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\network\mcpe\protocol\serializer\CommonTypes;

class HandshakePacket extends ProxyPacket implements ServerBoundPacket
{
    public const NETWORK_ID = ProxyProtocolInfo::HANDSHAKE_PACKET;

    /** @var string */
    public string $key;

    public static function create(string $key): self
    {
        $result = new self();
        $result->key = $key;
        return $result;
    }

    protected function encodePayload(ByteBufferWriter $out): void
    {
        CommonTypes::putString($out, $this->key);
    }

    protected function decodePayload(ByteBufferReader $in): void
    {
        $this->key = CommonTypes::getString($in);
    }

    public function handle(ProxyPacketHandlerInterface $handler, int $socketId): bool
    {
        return $handler->handleHandshake($this, $socketId);
    }
}
