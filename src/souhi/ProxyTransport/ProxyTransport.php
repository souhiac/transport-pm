<?php

declare(strict_types=1);

namespace souhi\ProxyTransport;

use pocketmine\plugin\PluginBase;
use souhi\ProxyTransport\libproxy\ProxyNetworkTransport;
use function date_default_timezone_set;
use function max;

class ProxyTransport extends PluginBase
{
    public function onLoad(): void
    {
        date_default_timezone_set('UTC');
    }

    public function onEnable(): void
    {
        $this->saveDefaultConfig();

        $config = $this->getConfig();
        $secretKey = (string) $config->get('secret-key', '');
        $handshakeTimeout = max(1, (int) $config->get('handshake-timeout', 5));

        if ($secretKey === '' || $secretKey === 'change-me') {
            $this->getLogger()->warning('Proxy secret-key is empty or set to the default value ("change-me"). Please configure a strong secret-key in config.yml!');
        }

        $network = $this->getServer()->getNetwork();
        $network->registerTransport(ProxyNetworkTransport::NAME, new ProxyNetworkTransport($this, $secretKey, $handshakeTimeout));
        $network->activateTransport(ProxyNetworkTransport::NAME);
        $this->getLogger()->info('§aProxy transport registered!');
    }
}
