<?php

declare(strict_types=1);

namespace souhi\Transport;

use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\EntityEventBroadcaster;
use pocketmine\network\mcpe\PacketBroadcaster;
use pocketmine\network\Transport;
use pocketmine\plugin\PluginBase;

final class NetworkTransport implements Transport
{
    public const NAME = "transport";

    public function __construct(
        private PluginBase $plugin,
        private TransportConfig $config
    ) {}

    public function createInterfaces(
        PacketBroadcaster $packetBroadcaster,
        EntityEventBroadcaster $entityEventBroadcaster,
        TypeConverter $typeConverter
    ): array {
        return [
            new NetworkInterface(
                $this->plugin,
                $this->plugin->getServer()->getPort(),
                $packetBroadcaster,
                $entityEventBroadcaster,
                $typeConverter,
                $this->config
            )
        ];
    }
}
