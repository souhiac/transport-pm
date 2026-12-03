<?php

declare(strict_types=1);


namespace souhi\ProxyTransport\libproxy\protocol;


final class ProxyProtocolInfo
{
    public const LOGIN_PACKET = 0x01;
    public const DISCONNECT_PACKET = 0x02;
    public const FORWARD_PACKET = 0x03;
    public const HANDSHAKE_PACKET = 0x04;
    public const PING_PACKET = 0x05;
    public const PONG_PACKET = 0x06;
    public const LATENCY_PACKET = 0x07;
}
