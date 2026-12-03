<?php

declare(strict_types=1);

namespace souhi\Transport;

use ErrorException;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\DataDecodeException;
use pmmp\encoding\LE;
use pmmp\thread\ThreadSafeArray;
use pocketmine\network\mcpe\compression\DecompressionException;
use pocketmine\network\mcpe\compression\ZlibCompressor;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\PacketDecodeException;
use pocketmine\network\mcpe\protocol\PacketPool;
use pocketmine\network\mcpe\protocol\serializer\PacketBatch;
use pocketmine\network\mcpe\protocol\types\CompressionAlgorithm;
use pocketmine\network\mcpe\raklib\PthreadsChannelReader;
use pocketmine\network\mcpe\raklib\SnoozeAwarePthreadsChannelWriter;
use pocketmine\network\PacketHandlingException;
use pocketmine\snooze\SleeperHandlerEntry;
use pocketmine\thread\log\AttachableThreadSafeLogger;
use pocketmine\utils\Binary;
use pocketmine\utils\BinaryDataException;
use raklib\generic\SocketException;
use Socket;
use souhi\Transport\handler\HandshakeTcpPacketHandler;
use souhi\Transport\handler\LoginTcpPacketHandler;
use souhi\Transport\handler\PacketHandlerAction;
use souhi\Transport\handler\PacketHandler;
use souhi\Transport\handler\PacketHandlerInspector;
use souhi\Transport\handler\TransportServerPacketHandler;
use souhi\Transport\handler\TcpPacketHandler;
use souhi\Transport\packet\DisconnectPacket;
use souhi\Transport\packet\ForwardPacket;
use souhi\Transport\packet\HandshakePacket;
use souhi\Transport\packet\LatencyPacket;
use souhi\Transport\packet\LoginPacket;
use souhi\Transport\packet\PacketInterface;
use souhi\Transport\packet\TransportBoundPacket;
use souhi\Transport\packet\PacketPool as TransportPacketPool;
use souhi\Transport\packet\ServerBoundPacket;
use souhi\Transport\security\TransportHandshake;
use function base64_encode;
use function bin2hex;
use function count;
use function function_exists;
use function hrtime;
use function intdiv;
use function min;
use function ord;
use function socket_accept;
use function socket_close;
use function socket_getpeername;
use function socket_last_error;
use function socket_read;
use function socket_recv;
use function socket_select;
use function socket_set_option;
use function socket_set_nonblock;
use function socket_shutdown;
use function socket_strerror;
use function strlen;
use function strtolower;
use function substr;
use function trim;
use function zstd_uncompress;
use const SO_LINGER;
use const SO_RCVTIMEO;
use const SO_SNDTIMEO;
use const SOL_TCP;
use const SOCKET_EWOULDBLOCK;
use const SOL_SOCKET;
use const TCP_NODELAY;

class TransportServer
{
    private const SERVER_SOCKET = -1;
    private const NOTIFY_SOCKET = -2;

    /** @var AttachableThreadSafeLogger */
    private AttachableThreadSafeLogger $logger;
    /** @var PthreadsChannelReader */
    private PthreadsChannelReader $mainToThreadReader;
    /** @var SnoozeAwarePthreadsChannelWriter */
    private SnoozeAwarePthreadsChannelWriter $threadToMainWriter;

    /** @var Socket */
    private Socket $serverSocket;
    /** @var Socket */
    private Socket $notifySocket;

    /** @var array<int, TransportConnection> */
    private array $connections = [];

    private TransportHandshake $handshake;
    private TransportConfig $config;
    private int $handshakeTimeoutMs;
    private TransportEventLoop $eventLoop;

    /** @var int */
    private int $socketId = 0;

    private ?PacketHandler $handler = null;
    /**
     * @var PacketHandlerAction[]|null
     * @phpstan-var array<class-string<PacketInterface>, PacketHandlerAction>|null
     */
    private ?array $handlerActions = null;

    private PacketHandler $handshakeTcpHandler;
    private PacketHandler $loginTcpHandler;
    private PacketHandler $authenticatedTcpHandler;

    /**
     * @phpstan-param ThreadSafeArray<int, string> $mainToThreadBuffer
     * @phpstan-param ThreadSafeArray<int, string> $threadToMainBuffer
     */
    public function __construct(AttachableThreadSafeLogger $logger, Socket $serverSocket, ThreadSafeArray $mainToThreadBuffer, ThreadSafeArray $threadToMainBuffer, SleeperHandlerEntry $sleeperEntry, Socket $notifySocket, TransportConfig $config)
    {
        $this->logger = $logger;
        $this->serverSocket = $serverSocket;
        $this->notifySocket = $notifySocket;
        $this->config = $config;
        $this->handshake = new TransportHandshake($config->getSecretKey());
        $this->handshakeTimeoutMs = $config->getHandshakeTimeout() * 1000;
        $this->eventLoop = new TransportEventLoop(function(): void {
            $this->runOnceInternal();
        });

        $this->mainToThreadReader = new PthreadsChannelReader($mainToThreadBuffer);
        $this->threadToMainWriter = new SnoozeAwarePthreadsChannelWriter($threadToMainBuffer, $sleeperEntry->createNotifier());

        $this->handshakeTcpHandler = new HandshakeTcpPacketHandler($this);
        $this->loginTcpHandler = new LoginTcpPacketHandler($this);
        $this->authenticatedTcpHandler = new TcpPacketHandler($this);

        $this->setHandler(new TransportServerPacketHandler($this));
    }

    public function getHandler(): ?PacketHandler
    {
        return $this->handler;
    }

    public function setHandler(?PacketHandler $handler): void
    {
        $this->handler = $handler;
        if ($this->handler !== null) {
            $this->handlerActions = PacketHandlerInspector::getHandlerActions($this->handler, TransportBoundPacket::class);
            $this->handler->setUp();
        } else {
            $this->handlerActions = null;
        }
    }

    public function getSocketTcpHandler(int $socketId): ?PacketHandler
    {
        return ($this->connections[$socketId] ?? null)?->getHandler();
    }

    public function setSocketTcpHandler(int $socketId, ?PacketHandler $handler): void
    {
        $connection = $this->connections[$socketId] ?? null;
        if ($connection === null) {
            return;
        }
        if ($handler !== null) {
            $actions = PacketHandlerInspector::getHandlerActions($handler, ServerBoundPacket::class);
            $connection->setHandler($handler, $actions);
            $handler->setUp();
        }
    }

    public function setAuthenticatedTcpHandler(PacketHandler $handler): void
    {
        $this->authenticatedTcpHandler = $handler;
    }

    public function isAuthenticated(int $socketId): bool
    {
        return ($this->connections[$socketId] ?? null)?->isAuthenticated() ?? false;
    }

    public function getHandshake(): TransportHandshake
    {
        return $this->handshake;
    }

    public function rejectHandshake(int $socketId): void
    {
        $this->logger->debug("Connection $socketId failed handshake authentication");
        try {
            $this->sendTransportPacket($socketId, DisconnectPacket::create('Invalid handshake key'));
        } catch (PacketHandlingException) {
            // Socket may already be closed
        }

        $this->closeSocket($socketId, 'Invalid handshake key', true);
    }

    public function completeHandshake(int $socketId, HandshakePacket $packet): void
    {
        $response = $this->handshake->createServerResponse($packet);

        try {
            $writer = new ByteBufferWriter();
            $response->encode($writer);
            $this->writeFrame($socketId, $writer->getData());
        } catch (PacketHandlingException $exception) {
            $this->closeSocket($socketId, $exception->getMessage(), true);
            return;
        }

        $connection = $this->connections[$socketId] ?? null;
        if ($connection === null) {
            return;
        }
        $connection->setEncryptionContext($this->handshake->createEncryptionContext($packet, $response));

        $this->logger->debug("Connection $socketId handshake completed; awaiting encrypted LoginPacket");
        $this->setSocketTcpHandler($socketId, $this->loginTcpHandler);
    }

    public function completeLogin(int $socketId, LoginPacket $packet): void
    {
        $connection = $this->connections[$socketId] ?? null;
        if ($connection === null) {
            return;
        }
        $connection->markAuthenticated();
        $this->setSocketTcpHandler($socketId, $this->authenticatedTcpHandler);

        $this->logger->debug("Connection $socketId authenticated session for " . $packet->getIp() . ':' . $packet->getPort());
        // Forward the complete Transport login metadata to the main thread, where NetworkSession is created.
        $this->putPacket($socketId, $packet);
    }

    public function waitShutdown(): void
    {
        foreach (array_keys($this->connections) as $socketId => $connectionId) {
            $this->closeSocket($socketId, "server shutdown", true);
        }

        while (count($this->connections) > 0) {
            $this->runEventLoopIteration();
        }

        @socket_close($this->serverSocket);
        @socket_close($this->notifySocket);
    }

    public function closeSocket(int $socketId, string $reason, bool $fromMain = false): void
    {
        $connection = $this->connections[$socketId] ?? null;
        $wasAuthenticated = $connection?->isAuthenticated() ?? false;

        if ($connection !== null) {
            $socket = $connection->getSocket();
            try {
                $connection->flushWrites();
            } catch (PacketHandlingException) {
                // The peer may already be gone; closing is still the correct isolation boundary.
            }
            try {
                socket_shutdown($socket);
            } catch (ErrorException $exception) {
                $this->logger->debug('Socket is not connected anymore.');
            }
            socket_close($socket);
            unset($this->connections[$socketId]);
        }

        $this->logger->debug("Connection $socketId closed: $reason");

        if (!$fromMain && $wasAuthenticated) {
            $this->putPacket($socketId, DisconnectPacket::create($reason));
        }
    }

    public function getSocket(int $socketId): ?Socket
    {
        return ($this->connections[$socketId] ?? null)?->getSocket();
    }

    public function putPacket(int $socketId, ServerBoundPacket $pk): void
    {
        $serializer = new ByteBufferWriter();
        LE::writeSignedInt($serializer, $socketId);

        $pk->encode($serializer);

        $this->threadToMainWriter->write($serializer->getData());
    }

    public function runEventLoopIteration(): void
    {
        $this->eventLoop->runOnce();
    }

    private function runOnceInternal(): void
    {
        foreach ($this->connections as $connectionId => $connection) {
            $connection->beginCycle();
        }

        $read = [];
        $write = [];
        foreach ($this->connections as $socketId => $connection) {
            $read[$socketId] = $connection->getSocket();
            if ($connection->hasPendingWrites()) {
                $write[$socketId] = $connection->getSocket();
            }
        }
        $read[self::SERVER_SOCKET] = $this->serverSocket;
        $read[self::NOTIFY_SOCKET] = $this->notifySocket;

        $except = null;

        $select = socket_select($read, $write, $except, $this->config->getSelectTimeoutSeconds());
        if ($select !== false && $select > 0) {
            foreach ($read as $socketId => $socket) {
                /** @var int $socketId */
                if ($socketId === self::NOTIFY_SOCKET) {
                    socket_read($socket, $this->config->getMaxFrameBytes()); //clean socket
                    $this->flushOutboundPackets();
                } elseif ($socketId === self::SERVER_SOCKET) {
                    $this->onServerSocketReceive();
                } else {
                    for ($frame = 0; $frame < $this->config->getMaxFramesPerCycle(); ++$frame) {
                        if (!$this->readConnection($socketId)) {
                            break;
                        }
                    }
                }
            }

            foreach ($write as $socketId => $_socket) {
                try {
                    ($this->connections[$socketId] ?? null)?->flushWrites();
                } catch (PacketHandlingException $exception) {
                    $this->closeSocket($socketId, $exception->getMessage());
                }
            }
        }

        $this->tickHandshakeTimeouts();
        $this->tickPings();
    }

    /**
     * Returns a monotonically increasing timestamp in milliseconds for RTT calculation.
     */
    protected function getTimeMs(): int
    {
        return intdiv(hrtime(true), 1_000_000);
    }

    private function tickHandshakeTimeouts(): void
    {
        if (count($this->connections) === 0) {
            return;
        }

        $now = $this->getTimeMs();
        foreach ($this->connections as $socketId => $connection) {
            if ($connection->isAuthenticated()) {
                continue;
            }
            $connectedAt = $connection->getAcceptedAtMs();
            if (($now - $connectedAt) < $this->handshakeTimeoutMs) {
                continue;
            }

            $this->logger->debug("Socket($socketId) timed out waiting for handshake/login");
            try {
                $this->sendTransportPacket($socketId, DisconnectPacket::create('Handshake timeout'));
            } catch (PacketHandlingException) {
                // ignore
            }
            $this->closeSocket($socketId, 'Handshake timeout', true);
        }
    }

    private function tickPings(): void
    {
        if (count($this->connections) === 0) {
            return;
        }

        $now = $this->getTimeMs();
        foreach ($this->connections as $socketId => $connection) {
            if (!$connection->isAuthenticated()) {
                continue;
            }
            $lastSent = $connection->getLastPingSentMs() ?? 0;
            if (($now - $lastSent) < $this->config->getPingIntervalMs()) {
                continue;
            }

            $pendingPing = $connection->getPendingPingTimestampMs();
            if ($pendingPing !== null && ($now - $pendingPing) < $this->config->getPingTimeoutMs()) {
                continue;
            }

            $this->sendPing($socketId, $now);
        }
    }

    private function sendPing(int $socketId, int $now): void
    {
        $connection = $this->connections[$socketId] ?? null;
        if ($connection === null) {
            return;
        }
        $connection->setLastPingSentMs($now);
        $connection->setPendingPingTimestampMs($now);

        try {
            $this->sendTransportPacket($socketId, LatencyPacket::createRequest($now));
        } catch (PacketHandlingException $e) {
            $this->closeSocket($socketId, $e->getMessage());
        }
    }

    public function completeLatencyCheck(int $socketId, LatencyPacket $packet): void
    {
        $connection = $this->connections[$socketId] ?? null;
        $expected = $connection?->getPendingPingTimestampMs();
        if ($expected === null || $expected !== $packet->getTimestamp()) {
            $this->logger->debug("Received unexpected or stale latency measurement from socket ($socketId): got timestamp " . $packet->getTimestamp());
            return;
        }

        $connection->setPendingPingTimestampMs(null);

        $now = $this->getTimeMs();
        if ($now < $packet->getTimestamp()) {
            $this->logger->debug("Received invalid latency measurement from socket ($socketId): timestamp is in the future by " . ($packet->getTimestamp() - $now) . ' ms');
            return;
        }

        $packet = LatencyPacket::createResponse(
            $packet->getTimestamp(),
            $packet->getUpstream(),
            $now - $packet->getTimestamp()
        );
        $this->putPacket($socketId, $packet);
    }

    private function unhandledPacketDebug(PacketInterface $packet, string $buffer, string $label): void
    {
        $debugSegment = substr($buffer, 0, 1024);
        $debugSegmentLength = strlen($debugSegment);
        $fullLength = strlen($buffer);
        $truncatedLabel = $debugSegmentLength === $fullLength ? '' : ' ... (' . ($fullLength - $debugSegmentLength) . ' bytes not shown)';
        $this->logger->debug($label . ': ' . $packet->getName() . " ($fullLength bytes): " . base64_encode($debugSegment) . $truncatedLabel);
    }

    private function flushOutboundPackets(): void
    {
        while (($payload = $this->mainToThreadReader->read()) !== null) {
            $stream = new ByteBufferReader($payload);
            $socketId = LE::readSignedInt($stream);

            try {
                if (($pk = TransportPacketPool::getInstance()->getPacket($payload, $stream->getOffset())) === null) {
                    throw new PacketHandlingException('Packet does not exist');
                }

                if (!($pk instanceof TransportBoundPacket)) {
                    throw new PacketHandlingException('Unexpected non-proxybound packet: ' . $pk->getName());
                }

                $handlerAction = PacketHandlerAction::DISCARD_WITH_DEBUG;
                if ($this->handlerActions !== null && isset($this->handlerActions[$pk::class])) {
                    $handlerAction = $this->handlerActions[$pk::class];
                }

                if ($handlerAction !== PacketHandlerAction::HANDLED) {
                    if ($handlerAction === PacketHandlerAction::DISCARD_WITH_DEBUG) {
                        $this->unhandledPacketDebug($pk, $payload, 'Discarded without decoding');
                    }
                    continue;
                }

                try {
                    $pk->decode($stream);
                } catch (PacketDecodeException $e) {
                    $this->logger->debug('Closed socket with id(' . $socketId . ') because packet was invalid: ' . $e->getMessage());
                    $this->closeSocket($socketId, 'Invalid Packet');
                    continue;
                }

                if ($stream->getUnreadLength() > 0 && !($pk instanceof ForwardPacket) && !($pk instanceof DisconnectPacket)) {
                    $remains = substr($stream->getData(), $stream->getOffset());
                    $this->logger->debug('Still ' . strlen($remains) . ' bytes unread in ' . $pk->getName() . ': ' . bin2hex($remains));
                    throw new PacketHandlingException('Trailing bytes after ' . $pk->getName());
                }

                if ($this->handler === null || !$pk->handle($this->handler, $socketId)) {
                    $this->unhandledPacketDebug($pk, $payload, 'Handler rejected');
                }
            } catch (\Throwable $exception) {
                $this->closeSocket($socketId, $exception->getMessage());
            }
        }
    }

    /**
     * Sends a payload to the client
     */
    public function sendPayload(int $socketId, string $payload): void
    {
        $connection = $this->connections[$socketId] ?? null;
        if ($connection === null) {
            throw new PacketHandlingException("Socket with id ($socketId) doesn't exist.");
        }
        if (($encryptionContext = $connection->getEncryptionContext()) !== null) {
            $payload = $encryptionContext->encrypt($payload);
        }

        $this->writeFrame($socketId, $payload);
    }

    /**
     * @throws PacketHandlingException
     */
    private function writeFrame(int $socketId, string $payload): void
    {
        $connection = $this->connections[$socketId] ?? null;
        if ($connection === null) {
            throw new PacketHandlingException('Socket with id (' . $socketId . ") doesn't exist.");
        }
        if (strlen($payload) < 1 || strlen($payload) > $this->config->getMaxFrameBytes()) {
            throw new PacketHandlingException('Outbound frame exceeds the configured limit');
        }

        $connection->enqueueFrame(Binary::writeInt(strlen($payload)) . $payload);
    }

    /**
     * Encodes and sends a TransportBoundPacket over TCP to the external proxy.
     *
     * @throws PacketHandlingException
     */
    public function sendTransportPacket(int $socketId, TransportBoundPacket $pk): void
    {
        $writer = new ByteBufferWriter();
        $pk->encode($writer);
        $this->sendPayload($socketId, $writer->getData());
    }

    /**
     * Sends a data packet to the main thread.
     */
    private function sendDataPacketToMain(int $socketId, string $payload): void
    {
        $this->putPacket($socketId, ForwardPacket::create($payload));
    }

    private function dispatchFrame(int $socketId, string $payload): void
    {
        try {
            $connection = $this->connections[$socketId] ?? null;
            if ($connection === null) {
                throw new PacketHandlingException('Connection no longer exists');
            }
            if (($encryptionContext = $connection->getEncryptionContext()) !== null) {
                $payload = $encryptionContext->decrypt($payload);
            }

            $stream = new ByteBufferReader($payload);

            if (($pk = TransportPacketPool::getInstance()->getPacket($payload)) === null) {
                throw new PacketHandlingException('Proxy packet does not exist');
            }

            if (!($pk instanceof ServerBoundPacket)) {
                throw new PacketHandlingException('Unexpected non-serverbound packet: ' . $pk->getName());
            }

            $handler = $connection->getHandler();
            $handlerActions = $connection->getHandlerActions();

            $handlerAction = PacketHandlerAction::DISCARD_WITH_DEBUG;
            if (isset($handlerActions[$pk::class])) {
                $handlerAction = $handlerActions[$pk::class];
            }

            if ($handlerAction !== PacketHandlerAction::HANDLED) {
                if (!$connection->isAuthenticated()) {
                    try {
                        $this->sendTransportPacket($socketId, DisconnectPacket::create('Unexpected packet before authentication'));
                    } catch (PacketHandlingException) {
                        // ignore
                    }
                    throw new PacketHandlingException('Unexpected packet before authentication: ' . $pk->getName());
                }
                if ($handlerAction === PacketHandlerAction::DISCARD_WITH_DEBUG) {
                    $this->unhandledPacketDebug($pk, $payload, 'Discarded TCP packet without decoding');
                }
                return;
            }

            try {
                $pk->decode($stream);
            } catch (PacketDecodeException $e) {
                $this->logger->debug('Closed socket with id(' . $socketId . ') because TCP packet was invalid: ' . $e->getMessage());
                $this->closeSocket($socketId, 'Invalid Packet');
                return;
            }

            if ($stream->getUnreadLength() > 0 && !($pk instanceof ForwardPacket) && !($pk instanceof DisconnectPacket)) {
                $remains = substr($stream->getData(), $stream->getOffset());
                $this->logger->debug('Still ' . strlen($remains) . ' bytes unread in ' . $pk->getName() . ': ' . bin2hex($remains));
                throw new PacketHandlingException('Trailing bytes after ' . $pk->getName());
            }

            if ($handler === null || !$pk->handle($handler, $socketId)) {
                $this->unhandledPacketDebug($pk, $payload, 'TCP handler rejected');
            }
        } catch (\Throwable $e) {
            $this->logger->logException($e);
            $this->closeSocket($socketId, $e->getMessage());
        }
    }

    /**
     * @see NetworkSession::handleEncoded($payload)
     * @throws PacketHandlingException
     */
    public function handleGameBatch(int $socketId, string $payload): void
    {
        if (strlen($payload) < 1) {
            throw new PacketHandlingException("No bytes in payload");
        }

        $compressionType = ord($payload[0]);
        $compressed = substr($payload, 1);

        try {
            $decompressed = match ($compressionType) {
                CompressionAlgorithm::NONE->value => $compressed,
                CompressionAlgorithm::ZLIB->value => (new ZlibCompressor(7, null, $this->config->getMaxDecompressedBatchBytes()))->decompress($compressed),
                CompressionAlgorithm::NONE->value - 1 => !function_exists('zstd_uncompress')
                    ? throw new DecompressionException("zstd extension is not loaded")
                    : (($d = zstd_uncompress($compressed)) === false ? throw new DecompressionException("Failed to decompress packet") : $d),
                default => throw new PacketHandlingException("Packet compressed with unexpected compression type $compressionType")
            };
        } catch (ErrorException|DecompressionException $e) {
            $this->logger->debug("Failed to decompress packet: " . base64_encode($compressed));
            throw PacketHandlingException::wrap($e, "Compressed packet batch decode error");
        }

        if (strlen($decompressed) > $this->config->getMaxDecompressedBatchBytes()) {
            throw new PacketHandlingException('Decompressed packet batch is too large');
        }

        try {
            $stream = new ByteBufferReader($decompressed);
            $count = 0;
            foreach (PacketBatch::decodeRaw($stream) as $packetIndex => $buffer) {
                if (++$count > $this->config->getMaxPacketsPerBatch()) {
                    throw new PacketHandlingException("Too many packets in batch");
                }
                $packet = PacketPool::getInstance()->getPacket($buffer);
                if ($packet === null) {
                    $this->logger->debug("Connection $socketId sent an unknown Bedrock packet");
                    throw new PacketHandlingException("Unknown packet received");
                }
                $this->sendDataPacketToMain($socketId, $buffer);
            }
        } catch (PacketDecodeException|DataDecodeException $e) {
            $this->logger->logException($e);
            throw PacketHandlingException::wrap($e, "Packet batch decode error");
        }
    }

    private function onServerSocketReceive(): void
    {
        $socket = socket_accept($this->serverSocket);
        if ($socket === false) {
            $this->logger->debug("Couldn't accept new socket request: " . socket_strerror(socket_last_error($this->serverSocket)));
        } else {
            try {
                if (count($this->connections) >= $this->config->getMaxConnections()) {
                    socket_close($socket);
                    $this->logger->warning('Rejected TCP connection: maximum connection limit reached');
                    return;
                }
                if (socket_getpeername($socket, $ip, $port)) {
                    $socketId = $this->socketId++;
                    $connection = new TransportConnection(
                        $socketId,
                        $socket,
                        $ip,
                        $port,
                        $this->getTimeMs(),
                        $this->config->getMaxReadBytesPerCycle(),
                        $this->config->getOutboundQueueBytes()
                    );
                    $this->connections[$socketId] = $connection;

                    $this->logger->debug('Connection ' . $socketId . ' accepted from ' . $ip . ':' . $port . ', awaiting handshake');

                    socket_set_option($socket, SOL_SOCKET, SO_LINGER, ["l_onoff" => 1, "l_linger" => 0]);
                    socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, ["sec" => 4, "usec" => 0]);
                    socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ["sec" => 4, "usec" => 0]);
                    if ($this->config->isTcpNoDelay()) {
                        socket_set_option($socket, SOL_TCP, TCP_NODELAY, 1);
                    }
                    socket_set_nonblock($socket);

                    $this->setSocketTcpHandler($socketId, $this->handshakeTcpHandler);
                } else {
                    $this->logger->debug('New socket request already disconnected: ' . socket_strerror(socket_last_error($this->serverSocket)));
                }
        } catch (\Throwable $exception) {
                $this->logger->debug('New socket request already disconnected: ' . socket_strerror(socket_last_error($this->serverSocket)));
            }
        }
    }

    private function readConnection(int $socketId): bool
    {
        $connection = $this->connections[$socketId] ?? null;
        if ($connection === null) {
            return false;
        }
        $rawFrameData = null;

        try {
            if ($connection->getRemainingFrameLength() > 0) {
                $rawFrameData = $this->readConnectionBytes($socketId, $connection->getRemainingFrameLength(), $connection->getFrameBuffer());
            } elseif (($rawFrameLength = $this->readConnectionBytes($socketId, 4 - strlen($connection->getHeaderBuffer()), $connection->getHeaderBuffer(), false)) !== null) {
                $connection->clearHeaderBuffer();
                try {
                    $packetLength = Binary::readInt($rawFrameLength);
                } catch (BinaryDataException $exception) {
                    throw new SocketException('Not enough bytes to read', 0, $exception);
                }

                if ($packetLength < 1 || $packetLength > $this->config->getMaxFrameBytes()) {
                    throw new SocketException('Invalid frame length: ' . $packetLength);
                }

                $connection->setPartialFrame($packetLength, '');

                $rawFrameData = $this->readConnectionBytes($socketId, $packetLength);
            }
        } catch (SocketException $exception) {
            $this->closeSocket($socketId, $exception->getMessage());
            $this->logger->debug('Socket(' . $socketId . ') returned ' . $exception->getMessage());
            return false;
        }

        // A null frame data indicates that there is not enough bytes to read.
        if ($rawFrameData !== null) {
            $connection->clearPartialFrame();
            $connection->recordFrame();
            $this->dispatchFrame($socketId, $rawFrameData);
            return true;
        }
        return false;
    }

    private function readConnectionBytes(int $socketId, int $remainingLength, string $previousBuffer = '', bool $frameBody = true): ?string
    {
        $connection = $this->connections[$socketId] ?? null;
        if ($connection === null) {
            throw new SocketException('client disconnect');
        }
        if ($connection->getRemainingReadBudget() <= 0) {
            return null;
        }

        $socket = $connection->getSocket();
        $length = min($this->config->getMaxFrameBytes(), $remainingLength, $connection->getRemainingReadBudget());
        $receivedLength = @socket_recv($socket, $buffer, $length, $this->getSocketReceiveFlags());

        if (!$receivedLength) {
            $errno = socket_last_error($socket);
            if ($errno === SOCKET_EWOULDBLOCK) {
                return null;
            }
            // Indicates that the socket was closed.
            if ($errno === 0) {
                throw new SocketException("client disconnect");
            }

            // Otherwise throw an exception as normal.
            throw new SocketException(strtolower(trim(socket_strerror($errno))) . " (errno $errno)", $errno);
        }

        if ($remainingLength === $receivedLength) {
            $connection->recordRead($receivedLength);
            return $previousBuffer . $buffer;
        }

        $connection->recordRead($receivedLength);
        if ($frameBody) {
            $connection->setPartialFrame($remainingLength - $receivedLength, $previousBuffer . $buffer);
        } else {
            $connection->setHeaderBuffer($previousBuffer . $buffer);
        }

        return null;
    }

    private function getSocketReceiveFlags(): int
    {
        return defined('MSG_DONTWAIT') ? MSG_DONTWAIT : 0;
    }
}
