<?php

declare(strict_types=1);

namespace souhi\Transport;

use Error;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\DataDecodeException;
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pmmp\thread\Thread as NativeThread;
use pmmp\thread\ThreadSafeArray;
use pocketmine\lang\KnownTranslationFactory;
use pocketmine\network\FilterNoisyPacketException;
use pocketmine\network\mcpe\compression\ZlibCompressor;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\EntityEventBroadcaster;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\PacketBroadcaster;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\mcpe\protocol\PacketPool;
use pocketmine\network\mcpe\raklib\PthreadsChannelReader;
use pocketmine\network\mcpe\raklib\PthreadsChannelWriter;
use pocketmine\network\NetworkInterface as PmmpNetworkInterface;
use pocketmine\network\NetworkInterfaceStartException;
use pocketmine\network\PacketHandlingException;
use pocketmine\network\TransportIdentityKey;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\Server;
use pocketmine\snooze\SleeperHandlerEntry;
use pocketmine\thread\ThreadCrashException;
use Socket;
use souhi\Transport\handler\PacketHandlerAction;
use souhi\Transport\handler\PacketHandler;
use souhi\Transport\handler\PacketHandlerInspector;
use souhi\Transport\handler\ServerPacketHandler;
use souhi\Transport\packet\DisconnectPacket;
use souhi\Transport\packet\PacketInterface;
use souhi\Transport\packet\TransportBoundPacket;
use souhi\Transport\packet\PacketPool as TransportPacketPool;
use souhi\Transport\packet\ServerBoundPacket;
use Throwable;
use function base64_encode;
use function bin2hex;
use function max;
use function socket_close;
use function socket_create_pair;
use function socket_last_error;
use function socket_strerror;
use function socket_write;
use function strlen;
use function substr;
use function trim;
use const AF_INET;
use const AF_UNIX;
use const SOCK_STREAM;
use const SOCKET_ENOPROTOOPT;
use const SOCKET_EPROTONOSUPPORT;

final class NetworkInterface implements PmmpNetworkInterface
{
    /** @var Server */
    private Server $server;
    /** @var TransportThread */
    private TransportThread $proxy;
    /** @var SleeperHandlerEntry */
    private SleeperHandlerEntry $sleeperEntry;
    /** @var Socket */
    private Socket $threadNotifier;
    /** @var PthreadsChannelWriter */
    private PthreadsChannelWriter $mainToThreadWriter;
    /** @var PthreadsChannelReader */
    private PthreadsChannelReader $threadToMainReader;

    /** @var int */
    private int $receiveBytes = 0;
    /** @var int */
    private int $sendBytes = 0;

    /** @var NetworkSession[] */
    private array $sessions = [];

    private ?PacketHandler $handler = null;
    /**
     * @var PacketHandlerAction[]|null
     * @phpstan-var array<class-string<PacketInterface>, PacketHandlerAction>|null
     */
    private ?array $handlerActions = null;

    /**
     * @throws NetworkInterfaceStartException
     */
    public function __construct(
        PluginBase $plugin,
        int $port,
        private PacketBroadcaster $packetBroadcaster,
        private EntityEventBroadcaster $entityEventBroadcaster,
        private TypeConverter $typeConverter,
        TransportConfig $config
    ) {
        $server = $plugin->getServer();

        $ret = @socket_create_pair(AF_UNIX, SOCK_STREAM, 0, $ipc);
        if (!$ret) {
            $err = socket_last_error();
            if (($err !== SOCKET_EPROTONOSUPPORT && $err !== SOCKET_ENOPROTOOPT) || !@socket_create_pair(AF_INET, SOCK_STREAM, 0, $ipc)) {
                throw new NetworkInterfaceStartException('Failed to open IPC socket: ' . trim(socket_strerror(socket_last_error())));
            }
        }

        /** @var Socket $threadNotifier */
        /** @var Socket $threadNotification */
        [$threadNotifier, $threadNotification] = $ipc;
        $this->threadNotifier = $threadNotifier;

        $this->server = $server;
        $this->sleeperEntry = $plugin->getServer()->getTickSleeper()->addNotifier(function (): void {
            while (($payload = $this->threadToMainReader->read()) !== null) {
                $this->onPacketReceive($payload);
            }
        });

        /** @phpstan-var ThreadSafeArray<int, string> $mainToThreadBuffer */
        $mainToThreadBuffer = new ThreadSafeArray();
        /** @phpstan-var ThreadSafeArray<int, string> $threadToMainBuffer */
        $threadToMainBuffer = new ThreadSafeArray();

        $this->proxy = new TransportThread(
            $server->getIp(),
            $port,
            $server->getLogger(),
            $mainToThreadBuffer,
            $threadToMainBuffer,
            $this->sleeperEntry,
            $threadNotification,
            $config,
        );

        $this->mainToThreadWriter = new PthreadsChannelWriter($mainToThreadBuffer);
        $this->threadToMainReader = new PthreadsChannelReader($threadToMainBuffer);

        $bandwidthTracker = $plugin->getServer()->getNetwork()->getBandwidthTracker();
        $plugin->getScheduler()->scheduleDelayedRepeatingTask(new ClosureTask(function () use ($bandwidthTracker): void {
            $bandwidthTracker->add($this->sendBytes, $this->receiveBytes);
            $this->sendBytes = 0;
            $this->receiveBytes = 0;
        }), 20, 20);

        $this->setHandler(new ServerPacketHandler($this));
    }

    public function getHandler(): ?PacketHandler
    {
        return $this->handler;
    }

    public function setHandler(?PacketHandler $handler): void
    {
        $this->handler = $handler;
        if ($this->handler !== null) {
            $this->handlerActions = PacketHandlerInspector::getHandlerActions($this->handler, ServerBoundPacket::class);
            $this->handler->setUp();
        } else {
            $this->handlerActions = null;
        }
    }

    public static function handleRawLatency(NetworkSession $session, int $upstream, int $downstream): void
    {
        $session->updatePing(max(0, $upstream) + max(0, $downstream));
    }

    public function start(): void
    {
        $this->server->getLogger()->debug('Waiting for Proxy to start...');
        $this->proxy->startAndWait(NativeThread::INHERIT_CONSTANTS); //HACK: MainLogger needs constants for exception logging
        $this->server->getLogger()->debug('Proxy booted successfully');
    }

    private function unhandledPacketDebug(PacketInterface $packet, string $buffer, string $label): void
    {
        $debugSegment = substr($buffer, 0, 1024);
        $debugSegmentLength = strlen($debugSegment);
        $fullLength = strlen($buffer);
        $truncatedLabel = $debugSegmentLength === $fullLength ? '' : ' ... (' . ($fullLength - $debugSegmentLength) . ' bytes not shown)';
        $this->server->getLogger()->debug($label . ': ' . $packet->getName() . " ($fullLength bytes): " . base64_encode($debugSegment) . $truncatedLabel);
    }

    private function onPacketReceive(string $buffer): void
    {
        $stream = new ByteBufferReader($buffer);
        $socketId = LE::readSignedInt($stream);
        $pidOffset = $stream->getOffset();

        try {
            if (($pk = TransportPacketPool::getInstance()->getPacket($buffer, $pidOffset)) === null) {
                throw new PacketHandlingException('Proxy packet with id (' . VarInt::unpackUnsignedInt(substr($buffer, $pidOffset)) . ') does not exist');
            }

            if (!($pk instanceof ServerBoundPacket)) {
                throw new PacketHandlingException('Unexpected non-serverbound packet: ' . $pk->getName());
            }

            $handlerAction = PacketHandlerAction::DISCARD_WITH_DEBUG;
            if ($this->handlerActions !== null && isset($this->handlerActions[$pk::class])) {
                $handlerAction = $this->handlerActions[$pk::class];
            }

            if ($handlerAction !== PacketHandlerAction::HANDLED) {
                if ($handlerAction === PacketHandlerAction::DISCARD_WITH_DEBUG) {
                    $this->unhandledPacketDebug($pk, $buffer, 'Discarded without decoding');
                }
                return;
            }

            try {
                $pk->decode($stream);
            } catch (PacketDecodeException $e) {
                $this->server->getLogger()->debug('Closed socket with id(' . $socketId . ') because packet was invalid: ' . $e->getMessage());
                $this->close($socketId, 'Invalid Packet');
                return;
            }

            if ($stream->getUnreadLength() > 0) {
                $remains = substr($stream->getData(), $stream->getOffset());
                $this->server->getLogger()->debug('Still ' . strlen($remains) . ' bytes unread in ' . $pk->getName() . ': ' . bin2hex($remains));
            }

            if ($this->handler === null || !$pk->handle($this->handler, $socketId)) {
                $this->unhandledPacketDebug($pk, $buffer, 'Handler rejected');
            }
        } catch (PacketHandlingException|DataDecodeException $exception) {
            $this->close($socketId, 'Error handling a Packet (Server)');

            $this->server->getLogger()->logException($exception);
        } catch (Throwable $exception) {
            $this->server->getLogger()->logException($exception);
            $this->disconnectWithInternalError($socketId);
        }
    }

    private function disconnectWithInternalError(int $socketId): void
    {
        $session = $this->getSession($socketId);
        if ($session !== null && $session->isConnected()) {
            try {
                $session->disconnectWithError(
                    reason: 'Internal server error',
                    disconnectScreenMessage: KnownTranslationFactory::pocketmine_disconnect_error_internal()
                );
                return;
            } catch (Throwable $disconnectException) {
                $this->server->getLogger()->logException($disconnectException);
            }
        }

        try {
            $this->close($socketId, 'Internal server error');
        } catch (Throwable $closeException) {
            $this->server->getLogger()->logException($closeException);
        }
    }

    /**
     * @throws PacketHandlingException
     */
    public function handleForwardedPayload(NetworkSession $session, string $payload): void
    {
        $packet = PacketPool::getInstance()->getPacket($payload);
        if ($packet === null) {
            $session->getLogger()->debug('Unknown packet: ' . base64_encode($payload));
            throw new PacketHandlingException('Unknown packet received');
        }
        try {
            $session->handleDataPacket($packet, $payload);
        } catch (PacketHandlingException $e) {
            $session->getLogger()->debug($packet->getName() . ': ' . base64_encode($payload));
            throw PacketHandlingException::wrap($e, 'Error processing ' . $packet->getName());
        } catch (FilterNoisyPacketException) {
            // noisy repeated packet ignored
        } catch (Throwable $e) {
            $session->getLogger()->debug($packet->getName() . ': ' . base64_encode($payload));
            $session->getLogger()->logException($e);
            $session->disconnectWithError(
                reason: 'Internal server error',
                disconnectScreenMessage: KnownTranslationFactory::pocketmine_disconnect_error_internal()
            );
            return;
        }
        $this->receiveBytes += strlen($payload);
    }

    public function tick(): void
    {
        if (!$this->proxy->isRunning()) {
            $e = $this->proxy->getCrashInfo();
            if ($e !== null) {
                throw new ThreadCrashException("Proxy crashed", $e);
            }
            throw new \Exception("Proxy Thread crashed without crash information");
        }
    }

    public function close(int $socketId, string $reason, bool $fromThread = false, bool $kicked = false): void
    {
        static $disconnectGuard = false;
        if ($disconnectGuard) {
            return;
        }

        $session = $this->getSession($socketId);
        unset($this->sessions[$socketId]);

        if (!$kicked && $session !== null) {
            /**
             * {@link NetworkSession::tryDisconnect()} is calling the current method when calls {@link PacketSender::close()}
             */
            $disconnectGuard = true;
            try {
                $session->onClientDisconnect($reason);
            } finally {
                $disconnectGuard = false;
            }
        }

        if (!$fromThread) {
            $this->putPacket($socketId, DisconnectPacket::create($reason));
        }
    }

    public function getSession(int $socketId): ?NetworkSession
    {
        return $this->sessions[$socketId] ?? null;
    }

    public function putPacket(int $socketId, TransportBoundPacket $pk, ?int $receiptId = null): void
    {
        $serializer = new ByteBufferWriter();
        LE::writeSignedInt($serializer, $socketId);

        $pk->encode($serializer);

        $buffer = $serializer->getData();
        $this->mainToThreadWriter->write($buffer);
        $this->sendBytes += strlen($buffer);

        try {
            socket_write($this->threadNotifier, "\x00"); // wakes up the socket_select function
        } catch (Error $exception) {
            $this->server->getLogger()->debug('Packet was send while the client was already shut down');
        }

        if ($receiptId !== null) {
            $this->getSession($socketId)?->handleAckReceipt($receiptId);
        }
    }

    public function createSession(
        int $socketId,
        string $ip,
        int $port,
        int $protocol,
        string $xuid,
        string $username,
        string $compressedClientData
    ): NetworkSession
    {
        $session = new NetworkSession(
            $this->server,
            $this->server->getNetwork()->getSessionManager(),
            PacketPool::getInstance(),
            new TransportPacketSender($socketId, $this),
            $this->packetBroadcaster,
            $this->entityEventBroadcaster,
            ZlibCompressor::getInstance(),
            $this->typeConverter,
            $ip,
            $port,
            new class implements TransportIdentityKey {
                public function getKey(): ?string
                {
                    return null;
                }

                public function verify(string $clientPublicKey): void
                {
                    // The authenticated identity is established by the encrypted Transport connection.
                }
            },
            true
        );

        $this->sessions[$socketId] = $session;
        TransportLoginBootstrap::start(
            $session,
            $this->server->getNetwork()->getSessionManager(),
            $protocol,
            $xuid,
            $username,
            $compressedClientData
        );
        return $session;
    }

    public function setName(string $name): void
    {
        //NOPEH
    }

    public function shutdown(): void
    {
        $this->proxy->shutdown();
        socket_write($this->threadNotifier, "\x00");
        $this->proxy->quit();

        @socket_close($this->threadNotifier);
        $this->server->getTickSleeper()->removeNotifier($this->sleeperEntry->getNotifierId());
    }
}
