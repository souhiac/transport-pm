<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy\protocol;

use pmmp\encoding\DataDecodeException;
use pmmp\encoding\VarInt;
use SplFixedArray;
use function substr;

class ProxyPacketPool
{
    /** @var self|null */
    protected static ?ProxyPacketPool $instance = null;
    /** @var SplFixedArray<ProxyPacket> */
    protected SplFixedArray $pool;

    public function __construct()
    {
        $this->pool = new SplFixedArray(256);

        $this->registerPacket(new LoginPacket());
        $this->registerPacket(new DisconnectPacket());
        $this->registerPacket(new ForwardPacket());
        $this->registerPacket(new HandshakePacket());
        $this->registerPacket(new PingPacket());
        $this->registerPacket(new PongPacket());
        $this->registerPacket(new LatencyPacket());
    }

    public function registerPacket(ProxyPacket $packet): void
    {
        $this->pool[$packet->pid()] = clone $packet;
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self;
        }
        return self::$instance;
    }

    /**
     * @throws DataDecodeException
     */
    public function getPacket(string $buffer, int $offset = 0): ?ProxyPacket
    {
        return $this->getPacketById(VarInt::unpackUnsignedInt($offset === 0 ? $buffer : substr($buffer, $offset)));
    }

    public function getPacketById(int $pid): ?ProxyPacket
    {
        return isset($this->pool[$pid]) ? clone $this->pool[$pid] : null;
    }
}
