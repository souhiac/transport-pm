<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy;

use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\EntityEventBroadcaster;
use pocketmine\network\mcpe\PacketBroadcaster;
use pocketmine\network\Transport;
use pocketmine\plugin\PluginBase;

final class ProxyNetworkTransport implements Transport
{
    public const NAME = "proxy";

    public function __construct(
        private PluginBase $plugin,
        private string $secretKey,
        private int $handshakeTimeout = 5
    ) {}

    public function createInterfaces(
        PacketBroadcaster $packetBroadcaster,
        EntityEventBroadcaster $entityEventBroadcaster,
        TypeConverter $typeConverter
    ): array {
        return [
            new ProxyNetworkInterface(
                $this->plugin,
                $this->plugin->getServer()->getPort(),
                $packetBroadcaster,
                $entityEventBroadcaster,
                $typeConverter,
                $this->secretKey,
                $this->handshakeTimeout
            )
        ];
    }
}
