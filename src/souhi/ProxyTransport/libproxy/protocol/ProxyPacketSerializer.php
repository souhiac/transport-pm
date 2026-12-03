<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pmmp\encoding\BE;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\DataDecodeException;
use function strlen;

final class ProxyPacketSerializer
{
    private function __construct()
    {
        //NOOP
    }

    /**
     * @throws DataDecodeException
     */
    public static function getIp(ByteBufferReader $in): string
    {
        return $in->readByteArray(BE::readUnsignedShort($in));
    }

    public static function putIp(ByteBufferWriter $out, string $ip): void
    {
        BE::writeUnsignedShort($out, strlen($ip));
        $out->writeByteArray($ip);
    }
}
