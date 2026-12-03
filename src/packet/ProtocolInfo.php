<?php

declare(strict_types=1);


namespace souhi\Transport\packet;


final class ProtocolInfo
{
    public const PROTOCOL_VERSION = 2;
    public const CAPABILITY_ENCRYPTION = 1;

    public const LOGIN_PACKET = 0x01;
    public const DISCONNECT_PACKET = 0x02;
    public const FORWARD_PACKET = 0x03;
    public const HANDSHAKE_PACKET = 0x04;
    public const LATENCY_PACKET = 0x05;
    public const HANDSHAKE_RESPONSE_PACKET = 0x08;
}
