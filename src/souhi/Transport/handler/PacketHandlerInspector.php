<?php

declare(strict_types=1);

namespace souhi\Transport\handler;

use GlobalLogger;
use pocketmine\utils\AssumptionFailedError;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;
use souhi\Transport\packet\PacketInterface;
use souhi\Transport\packet\TransportPacket;
use souhi\Transport\handler\PacketHandlerInterface;
use function assert;
use function implode;
use function is_a;
use function sort;
use const SORT_STRING;

/**
 * Uses reflection to find out what packets a PacketHandler class will actually process, so that decoding can be
 * skipped for packets that are never handled. The reflected information is cached for subsequent use.
 */
final class PacketHandlerInspector
{
    /**
     * @var PacketHandlerAction[][]
     * @phpstan-var array<string, array<class-string<PacketInterface>, PacketHandlerAction>>
     */
    private static array $cache = [];

    /**
     * @phpstan-param class-string<PacketInterface>|null $expectedDirection
     * @return PacketHandlerAction[]
     * @phpstan-return array<class-string<PacketInterface>, PacketHandlerAction>
     */
    public static function getHandlerActions(PacketHandler $handler, ?string $expectedDirection = null): array
    {
        $cacheKey = $handler::class . ':' . ($expectedDirection ?? '*');
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        $whitelist = [];
        $interface = new ReflectionClass(PacketHandlerInterface::class);
        $handlerReflect = new ReflectionClass($handler);

        foreach ($interface->getMethods(ReflectionMethod::IS_PUBLIC) as $methodName => $handlerMethod) {
            try {
                $implementation = $handlerReflect->getMethod($handlerMethod->getName());
            } catch (ReflectionException) {
                throw new AssumptionFailedError('PacketHandler implements PacketHandlerInterface, this should be impossible');
            }

            $packetArg = $implementation->getParameters()[0] ?? throw new AssumptionFailedError('PacketHandlerInterface method should always have a packet as the first argument');
            $packetArgType = $packetArg->getType();
            if (!$packetArgType instanceof ReflectionNamedType) {
                continue;
            }
            $packetClass = $packetArgType->getName();
            assert(is_a($packetClass, TransportPacket::class, true));

            $implementor = $implementation->getDeclaringClass()->getName();

            if ($expectedDirection !== null && !is_a($packetClass, $expectedDirection, true)) {
                if ($implementor !== PacketHandler::class) {
                    $shortName = (new ReflectionClass($packetClass))->getShortName();
                    $directionShortName = (new ReflectionClass($expectedDirection))->getShortName();
                    GlobalLogger::get()->warning($handler::class . " implements handler for $shortName, which does not implement $directionShortName");
                }
                continue;
            }

            $whitelist[$packetClass] = $implementor !== PacketHandler::class
                ? PacketHandlerAction::HANDLED
                : PacketHandlerAction::DISCARD_WITH_DEBUG;
        }

        foreach ($handlerReflect->getAttributes(SilentDiscard::class) as $attributeIndex => $attribute) {
            $info = $attribute->newInstance();
            $packetClass = $info->packetClass;
            if ($expectedDirection !== null && !is_a($packetClass, $expectedDirection, true)) {
                $shortName = (new ReflectionClass($packetClass))->getShortName();
                $directionShortName = (new ReflectionClass($expectedDirection))->getShortName();
                GlobalLogger::get()->warning("#[SilentDiscard($shortName)] has no effect on " . $handler::class . ", as $shortName does not implement $directionShortName");
                continue;
            }
            if (isset($whitelist[$packetClass]) && $whitelist[$packetClass] !== PacketHandlerAction::DISCARD_WITH_DEBUG) {
                $shortName = (new ReflectionClass($packetClass))->getShortName();
                GlobalLogger::get()->warning("#[SilentDiscard($shortName)] has no effect on " . $handler::class . ", as the handler for $shortName is implemented");
                continue;
            }
            $whitelist[$packetClass] = PacketHandlerAction::DISCARD_SILENT;
        }

        $allowedPackets = [];
        foreach ($whitelist as $packetClass => $action) {
            if ($action === PacketHandlerAction::HANDLED) {
                $allowedPackets[] = (new ReflectionClass($packetClass))->getShortName();
            }
        }
        sort($allowedPackets, SORT_STRING);
        GlobalLogger::get()->debug('Packets handled by ' . $handler::class . ': ' . implode(', ', $allowedPackets));

        return self::$cache[$cacheKey] = $whitelist;
    }
}
