<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\DataDecodeException;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use ReflectionClass;

abstract class ProxyPacket implements Packet
{
    public const NETWORK_ID = 0;

    public function pid(): int
    {
        return $this::NETWORK_ID;
    }

    public function getName(): string
    {
        return (new ReflectionClass($this))->getShortName();
    }

    final public function encode(ByteBufferWriter $out): void
    {
        VarInt::writeUnsignedInt($out, static::NETWORK_ID);
        $this->encodePayload($out);
    }

    abstract protected function encodePayload(ByteBufferWriter $out): void;

    /**
     * @throws PacketDecodeException
     */
    final public function decode(ByteBufferReader $in): void
    {
        try {
            $pid = VarInt::readUnsignedInt($in);
            if ($pid !== static::NETWORK_ID) {
                throw new PacketDecodeException('Expected ' . static::NETWORK_ID . " for packet ID, got $pid");
            }
            $this->decodePayload($in);
        } catch (DataDecodeException|PacketDecodeException $e) {
            throw PacketDecodeException::wrap($e, $this->getName());
        }
    }

    /**
     * @throws DataDecodeException
     * @throws PacketDecodeException
     */
    abstract protected function decodePayload(ByteBufferReader $in): void;
}
