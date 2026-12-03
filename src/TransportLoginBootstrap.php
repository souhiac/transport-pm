<?php

declare(strict_types=1);

namespace souhi\Transport;

use JsonMapper;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\NetworkSessionManager;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use pocketmine\network\mcpe\protocol\types\login\clientdata\ClientData;
use pocketmine\network\mcpe\protocol\types\login\clientdata\ClientDataToSkinDataHelper;
use pocketmine\network\PacketHandlingException;
use pocketmine\player\Player;
use pocketmine\player\PlayerInfo;
use pocketmine\player\XboxLivePlayerInfo;
use Ramsey\Uuid\Uuid;
use function json_decode;
use function md5;
use function ord;
use function zlib_decode;
use const JSON_THROW_ON_ERROR;

/**
 * Starts the PocketMine session from the encrypted Transport login metadata.
 * The normal Bedrock RequestNetworkSettings/Login/JWT sequence is intentionally not used here.
 */
final class TransportLoginBootstrap
{
    public static function start(
        NetworkSession $session,
        NetworkSessionManager $sessionManager,
        int $protocol,
        string $xuid,
        string $username,
        string $compressedClientData
    ): void {
        if ($protocol !== ProtocolInfo::CURRENT_PROTOCOL) {
            throw new PacketHandlingException('Unsupported Bedrock protocol from Waterdog: ' . $protocol);
        }
        if ($xuid === '') {
            throw new PacketHandlingException('Transport login did not contain an Xbox Live XUID');
        }
        if (!Player::isValidUserName($username)) {
            throw new PacketHandlingException('Invalid username in Transport login: ' . $username);
        }

        $json = zlib_decode($compressedClientData);
        if ($json === false) {
            throw new PacketHandlingException('Unable to decompress Transport client data');
        }
        try {
            /** @var mixed $clientDataArray */
            $clientDataArray = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw PacketHandlingException::wrap($exception, 'Unable to decode Transport client data JSON');
        }
        if (!is_array($clientDataArray)) {
            throw new PacketHandlingException('Transport client data must be a JSON object');
        }

        $mapper = new JsonMapper();
        $mapper->bExceptionOnMissingData = true;
        $mapper->bStrictObjectTypeChecking = true;
        $mapper->bEnforceMapType = false;
        try {
            /** @var ClientData $clientData */
            $clientData = $mapper->map($clientDataArray, new ClientData());
            $skin = $session->getTypeConverter()->getSkinAdapter()->fromSkinData(
                ClientDataToSkinDataHelper::fromClientData($clientData)
            );
        } catch (\JsonMapper_Exception|\InvalidArgumentException $exception) {
            throw PacketHandlingException::wrap($exception, 'Invalid Transport client data');
        }

        $info = new XboxLivePlayerInfo(
            $xuid,
            $username,
            self::calculateUuidFromXuid($xuid),
            $skin,
            $clientData->LanguageCode,
            (array) $clientData
        );

        // RequestNetworkSettings and the vanilla Login packet have already been consumed by Waterdog. Continue with
        // PocketMine's normal post-settings session transition, then complete authentication from Transport metadata.
        self::invokePrivate($session, 'onSessionStartSuccess');
        self::setPrivate($session, 'info', $info);
        $sessionManager->markLoginReceived($session);

        // Transport already authenticated the proxy connection. A non-null key keeps PocketMine from starting a
        // second Bedrock encryption handshake; the transport's AEAD layer remains the connection boundary.
        self::invokePrivate($session, 'setAuthenticationStatus', true, false, null, "\x00");

        // Waterdog already completed the resource-pack phase. PocketMine's normal auth callback installs a
        // ResourcePacksPacketHandler, so replace it immediately and continue with player creation.
        $session->setHandler(null);
        self::invokePrivate($session, 'createPlayer');
    }

    private static function calculateUuidFromXuid(string $xuid): \Ramsey\Uuid\UuidInterface
    {
        $hash = md5('pocket-auth-1-xuid:' . $xuid, true);
        $hash[6] = chr((ord($hash[6]) & 0x0f) | 0x30);
        $hash[8] = chr((ord($hash[8]) & 0x3f) | 0x80);
        return Uuid::fromBytes($hash);
    }

    private static function setPrivate(object $object, string $name, mixed $value): void
    {
        $property = (new \ReflectionClass($object))->getProperty($name);
        $property->setValue($object, $value);
    }

    private static function invokePrivate(object $object, string $name, mixed ...$arguments): mixed
    {
        $method = (new \ReflectionClass($object))->getMethod($name);
        return $method->invoke($object, ...$arguments);
    }
}
