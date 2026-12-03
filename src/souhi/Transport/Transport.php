<?php

declare(strict_types=1);

namespace souhi\Transport;

use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\event\EventPriority;
use pocketmine\network\mcpe\protocol\ResourcePackChunkDataPacket;
use pocketmine\network\mcpe\protocol\ResourcePackDataInfoPacket;
use pocketmine\network\mcpe\protocol\ResourcePackStackPacket;
use pocketmine\network\mcpe\protocol\ResourcePacksInfoPacket;
use pocketmine\plugin\PluginBase;
use function date_default_timezone_set;

class Transport extends PluginBase
{
    public function onLoad(): void
    {
        date_default_timezone_set('UTC');
    }

    public function onEnable(): void
    {
        $this->saveDefaultConfig();
        $this->forceProxyOnlyTransport();

        $this->getServer()->getPluginManager()->registerEvent(
            DataPacketSendEvent::class,
            function (DataPacketSendEvent $event): void {
                $packets = array_values(array_filter(
                    $event->getPackets(),
                    static fn (object $packet): bool => !$packet instanceof ResourcePackChunkDataPacket
                        && !$packet instanceof ResourcePackDataInfoPacket
                        && !$packet instanceof ResourcePackStackPacket
                        && !$packet instanceof ResourcePacksInfoPacket
                ));
                $event->setPackets($packets);
            },
            EventPriority::HIGHEST,
            $this
        );

        $config = TransportConfig::fromConfig($this->getConfig());
        $secretKey = $config->getSecretKey();

        if ($secretKey === '' || $secretKey === 'change-me') {
            $this->getLogger()->warning('Transport secret-key is empty or set to the default value ("change-me"). Please configure a strong secret-key in config.yml!');
        }

        $network = $this->getServer()->getNetwork();
        $network->registerTransport(NetworkTransport::NAME, new NetworkTransport($this, $config));
        $network->activateTransport(NetworkTransport::NAME);
        $this->getLogger()->info('Transport registered in proxy-only mode. RakNet and NetherNet are disabled.');
    }

    private function forceProxyOnlyTransport(): void
    {
        // Server startup reads transport.name after POSTWORLD plugins are enabled. Override the cached property here
        // so the built-in RakNet/NetherNet transports are never activated while this plugin is installed.
        $configGroup = $this->getServer()->getConfigGroup();
        $propertyCache = new \ReflectionProperty($configGroup, 'propertyCache');
        $cache = $propertyCache->getValue($configGroup);
        $cache['transport.name'] = NetworkTransport::NAME;
        $propertyCache->setValue($configGroup, $cache);
    }
}
