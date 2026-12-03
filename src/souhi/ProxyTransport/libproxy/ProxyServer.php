<?php

declare(strict_types=1);

namespace souhi\ProxyTransport\libproxy;

use ErrorException;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\DataDecodeException;
use pmmp\encoding\LE;
use pmmp\thread\ThreadSafeArray;
use pocketmine\network\mcpe\compression\DecompressionException;
use pocketmine\network\mcpe\compression\ZlibCompressor;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\PacketRateLimiter;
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
use pocketmine\utils\Utils;
use raklib\generic\SocketException;
use Socket;
use souhi\ProxyTransport\libproxy\handler\HandshakeTcpPacketHandler;
use souhi\ProxyTransport\libproxy\handler\LoginTcpPacketHandler;
use souhi\ProxyTransport\libproxy\handler\PacketHandlerAction;
use souhi\ProxyTransport\libproxy\handler\ProxyPacketHandler;
use souhi\ProxyTransport\libproxy\handler\ProxyPacketHandlerInspector;
use souhi\ProxyTransport\libproxy\handler\ProxyServerPacketHandler;
use souhi\ProxyTransport\libproxy\handler\ProxyTcpPacketHandler;
use souhi\ProxyTransport\libproxy\protocol\DisconnectPacket;
use souhi\ProxyTransport\libproxy\protocol\ForwardPacket;
use souhi\ProxyTransport\libproxy\protocol\LatencyPacket;
use souhi\ProxyTransport\libproxy\protocol\LoginPacket;
use souhi\ProxyTransport\libproxy\protocol\Packet;
use souhi\ProxyTransport\libproxy\protocol\PingPacket;
use souhi\ProxyTransport\libproxy\protocol\ProxyBoundPacket;
use souhi\ProxyTransport\libproxy\protocol\ProxyPacketPool;
use souhi\ProxyTransport\libproxy\protocol\ServerBoundPacket;
use function base64_encode;
use function bin2hex;
use function count;
use function function_exists;
use function hash_equals;
use function hrtime;
use function intdiv;
use function max;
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
use function socket_shutdown;
use function socket_strerror;
use function socket_write;
use function strlen;
use function strtolower;
use function substr;
use function trim;
use function zstd_uncompress;
use const MSG_DONTWAIT;
use const MSG_WAITALL;
use const SO_LINGER;
use const SO_RCVTIMEO;
use const SO_SNDTIMEO;
use const SOCKET_EWOULDBLOCK;
use const SOL_SOCKET;

class ProxyServer
{
    private const SERVER_SOCKET = -1;
    private const NOTIFY_SOCKET = -2;

    private const MAX_FRAME_LENGTH = 65535;

    private const PING_INTERVAL_MS = 2000;
    private const PING_TIMEOUT_MS = 10000;
    private const SELECT_TIMEOUT_SEC = 1;

    private const LENGTH_NEEDED = 0;
    private const BUFFER = 1;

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

    /** @var Socket[] */
    private array $sockets = [];

    /** @phpstan-var array<int, PacketRateLimiter> */
    private array $gamePacketLimiter = [];
    /** @phpstan-var array<int, PacketRateLimiter> */
    private array $batchPacketLimiter = [];

    /** @phpstan-var array<int, array{0: int, 1: string}> */
    private array $socketBuffer = [];

    /** @phpstan-var array<int, int> */
    private array $lastPingSentMs = [];
    /** @phpstan-var array<int, int> */
    private array $pendingPings = [];

    /** @phpstan-var array<int, int> */
    private array $unauthenticatedSinceMs = [];
    /** @phpstan-var array<int, true> */
    private array $authenticatedSockets = [];

    private string $secretKey;
    private int $handshakeTimeoutMs;

    /** @var int */
    private int $socketId = 0;

    private ?ProxyPacketHandler $handler = null;
    /**
     * @var PacketHandlerAction[]|null
     * @phpstan-var array<class-string<Packet>, PacketHandlerAction>|null
     */
    private ?array $handlerActions = null;

    private ProxyPacketHandler $handshakeTcpHandler;
    private ProxyPacketHandler $loginTcpHandler;
    private ProxyPacketHandler $authenticatedTcpHandler;

    /** @phpstan-var array<int, ProxyPacketHandler> */
    private array $socketTcpHandlers = [];
    /** @phpstan-var array<int, array<class-string<Packet>, PacketHandlerAction>> */
    private array $socketTcpHandlerActions = [];

    /**
     * @phpstan-param ThreadSafeArray<int, string> $mainToThreadBuffer
     * @phpstan-param ThreadSafeArray<int, string> $threadToMainBuffer
     */
    public function __construct(AttachableThreadSafeLogger $logger, Socket $serverSocket, ThreadSafeArray $mainToThreadBuffer, ThreadSafeArray $threadToMainBuffer, SleeperHandlerEntry $sleeperEntry, Socket $notifySocket, string $secretKey, int $handshakeTimeout = 5)
    {
        $this->logger = $logger;
        $this->serverSocket = $serverSocket;
        $this->notifySocket = $notifySocket;
        $this->secretKey = $secretKey;
        $this->handshakeTimeoutMs = max(1, $handshakeTimeout) * 1000;

        $this->mainToThreadReader = new PthreadsChannelReader($mainToThreadBuffer);
        $this->threadToMainWriter = new SnoozeAwarePthreadsChannelWriter($threadToMainBuffer, $sleeperEntry->createNotifier());

        $this->handshakeTcpHandler = new HandshakeTcpPacketHandler($this);
        $this->loginTcpHandler = new LoginTcpPacketHandler($this);
        $this->authenticatedTcpHandler = new ProxyTcpPacketHandler($this);

        $this->setHandler(new ProxyServerPacketHandler($this));
    }

    public function getHandler(): ?ProxyPacketHandler
    {
        return $this->handler;
    }

    public function setHandler(?ProxyPacketHandler $handler): void
    {
        $this->handler = $handler;
        if ($this->handler !== null) {
            $this->handlerActions = ProxyPacketHandlerInspector::getHandlerActions($this->handler, ProxyBoundPacket::class);
            $this->handler->setUp();
        } else {
            $this->handlerActions = null;
        }
    }

    public function getSocketTcpHandler(int $socketId): ?ProxyPacketHandler
    {
        return $this->socketTcpHandlers[$socketId] ?? null;
    }

    public function setSocketTcpHandler(int $socketId, ?ProxyPacketHandler $handler): void
    {
        if ($handler !== null) {
            $this->socketTcpHandlers[$socketId] = $handler;
            $this->socketTcpHandlerActions[$socketId] = ProxyPacketHandlerInspector::getHandlerActions($handler, ServerBoundPacket::class);
            $handler->setUp();
        } else {
            unset($this->socketTcpHandlers[$socketId], $this->socketTcpHandlerActions[$socketId]);
        }
    }

    public function setAuthenticatedTcpHandler(ProxyPacketHandler $handler): void
    {
        $this->authenticatedTcpHandler = $handler;
    }

    public function isAuthenticated(int $socketId): bool
    {
        return isset($this->authenticatedSockets[$socketId]);
    }

    public function verifyHandshake(int $socketId, string $key): void
    {
        if (empty($this->secretKey) || !hash_equals($this->secretKey, $key)) {
            $this->logger->debug("Socket($socketId) failed handshake authentication");
            try {
                $this->sendProxyPacket($socketId, DisconnectPacket::create('Invalid handshake key'));
            } catch (PacketHandlingException) {
                // ignore, socket may already be closed
            }
            $this->closeSocket($socketId, 'Invalid handshake key', true);
            return;
        }

        $this->logger->debug("Socket($socketId) passed handshake authentication, awaiting LoginPacket");
        $this->setSocketTcpHandler($socketId, $this->loginTcpHandler);
    }

    public function completeLogin(int $socketId, string $ip, int $port): void
    {
        unset($this->unauthenticatedSinceMs[$socketId]);
        $this->authenticatedSockets[$socketId] = true;
        $this->setSocketTcpHandler($socketId, $this->authenticatedTcpHandler);

        $this->logger->debug("Socket($socketId) authenticated session for $ip:$port");
        $this->putPacket($socketId, LoginPacket::create($ip, $port));
    }

    public function waitShutdown(): void
    {
        foreach ($this->sockets as $socketId => $socket) {
            $this->closeSocket($socketId, "server shutdown", true);
        }

        while (count($this->sockets) > 0) {
            $this->tickProcessor();
        }

        @socket_close($this->serverSocket);
        @socket_close($this->notifySocket);
    }

    public function closeSocket(int $socketId, string $reason, bool $fromMain = false): void
    {
        $wasAuthenticated = isset($this->authenticatedSockets[$socketId]);

        if (($socket = $this->getSocket($socketId)) !== null) {
            try {
                socket_shutdown($socket);
            } catch (ErrorException $exception) {
                $this->logger->debug('Socket is not connected anymore.');
            }
            socket_close($socket);
            unset(
                $this->sockets[$socketId],
                $this->socketBuffer[$socketId],
                $this->gamePacketLimiter[$socketId],
                $this->batchPacketLimiter[$socketId],
                $this->lastPingSentMs[$socketId],
                $this->pendingPings[$socketId],
                $this->socketTcpHandlers[$socketId],
                $this->socketTcpHandlerActions[$socketId],
                $this->unauthenticatedSinceMs[$socketId],
                $this->authenticatedSockets[$socketId]
            );
        }

        $this->logger->debug("Disconnected socket with id " . $socketId);

        if (!$fromMain && $wasAuthenticated) {
            $this->putPacket($socketId, DisconnectPacket::create($reason));
        }
    }

    public function getSocket(int $socketId): ?Socket
    {
        return $this->sockets[$socketId] ?? null;
    }

    private function getGamePacketLimiter(int $streamIdentifier): PacketRateLimiter
    {
        return $this->gamePacketLimiter[$streamIdentifier] ??= new PacketRateLimiter("Game Packets", 2, 100);
    }

    private function getBatchPacketLimiter(int $streamIdentifier): PacketRateLimiter
    {
        return $this->batchPacketLimiter[$streamIdentifier] ??= new PacketRateLimiter("Batch Packets", 2, 100);
    }

    public function putPacket(int $socketId, ServerBoundPacket $pk): void
    {
        $serializer = new ByteBufferWriter();
        LE::writeSignedInt($serializer, $socketId);

        $pk->encode($serializer);

        $this->threadToMainWriter->write($serializer->getData());
    }

    public function tickProcessor(): void
    {
        $read = $this->sockets;
        $read[self::SERVER_SOCKET] = $this->serverSocket;
        $read[self::NOTIFY_SOCKET] = $this->notifySocket;

        $write = null;
        $except = null;

        $select = socket_select($read, $write, $except, self::SELECT_TIMEOUT_SEC);
        if ($select !== false && $select > 0) {
            foreach ($read as $socketId => $socket) {
                /** @var int $socketId */
                if ($socketId === self::NOTIFY_SOCKET) {
                    socket_read($socket, self::MAX_FRAME_LENGTH); //clean socket
                    $this->pushSockets();
                } elseif ($socketId === self::SERVER_SOCKET) {
                    $this->onServerSocketReceive();
                } else {
                    $this->onSocketReceive($socketId);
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
        if (count($this->unauthenticatedSinceMs) === 0) {
            return;
        }

        $now = $this->getTimeMs();
        foreach ($this->unauthenticatedSinceMs as $socketId => $connectedAt) {
            if (($now - $connectedAt) < $this->handshakeTimeoutMs) {
                continue;
            }

            $this->logger->debug("Socket($socketId) timed out waiting for handshake/login");
            try {
                $this->sendProxyPacket($socketId, DisconnectPacket::create('Handshake timeout'));
            } catch (PacketHandlingException) {
                // ignore
            }
            $this->closeSocket($socketId, 'Handshake timeout', true);
        }
    }

    private function tickPings(): void
    {
        if (count($this->authenticatedSockets) === 0) {
            return;
        }

        $now = $this->getTimeMs();
        foreach ($this->authenticatedSockets as $socketId => $_true) {
            $lastSent = $this->lastPingSentMs[$socketId] ?? 0;
            if (($now - $lastSent) < self::PING_INTERVAL_MS) {
                continue;
            }

            if (isset($this->pendingPings[$socketId]) && ($now - $this->pendingPings[$socketId]) < self::PING_TIMEOUT_MS) {
                continue;
            }

            $this->sendPing($socketId, $now);
        }
    }

    private function sendPing(int $socketId, int $now): void
    {
        $this->lastPingSentMs[$socketId] = $now;
        $this->pendingPings[$socketId] = $now;

        try {
            $this->sendProxyPacket($socketId, PingPacket::create($now));
        } catch (PacketHandlingException $e) {
            $this->closeSocket($socketId, $e->getMessage());
        }
    }

    public function handlePong(int $socketId, int $timestamp, int $upstreamLatency): void
    {
        $expected = $this->pendingPings[$socketId] ?? null;
        if ($expected === null || $expected !== $timestamp) {
            $this->logger->debug("Received unexpected or stale PongPacket from socket ($socketId): got timestamp $timestamp");
            return;
        }

        unset($this->pendingPings[$socketId]);

        $now = $this->getTimeMs();
        if ($now < $timestamp) {
            $this->logger->debug("Received invalid PongPacket from socket ($socketId): timestamp is in the future by " . ($timestamp - $now) . ' ms');
            return;
        }

        $downstream = $now - $timestamp;
        $upstream = max(0, $upstreamLatency);

        $this->putPacket($socketId, LatencyPacket::create($upstream, $downstream));
    }

    private function unhandledPacketDebug(Packet $packet, string $buffer, string $label): void
    {
        $debugSegment = substr($buffer, 0, 1024);
        $debugSegmentLength = strlen($debugSegment);
        $fullLength = strlen($buffer);
        $truncatedLabel = $debugSegmentLength === $fullLength ? '' : ' ... (' . ($fullLength - $debugSegmentLength) . ' bytes not shown)';
        $this->logger->debug($label . ': ' . $packet->getName() . " ($fullLength bytes): " . base64_encode($debugSegment) . $truncatedLabel);
    }

    private function pushSockets(): void
    {
        while (($payload = $this->mainToThreadReader->read()) !== null) {
            $stream = new ByteBufferReader($payload);
            $socketId = LE::readSignedInt($stream);

            try {
                if (($pk = ProxyPacketPool::getInstance()->getPacket($payload, $stream->getOffset())) === null) {
                    throw new PacketHandlingException('Packet does not exist');
                }

                if (!($pk instanceof ProxyBoundPacket)) {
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
                } catch (PacketDecodeException|DataDecodeException $e) {
                    $this->logger->debug('Closed socket with id(' . $socketId . ') because packet was invalid: ' . $e->getMessage());
                    $this->closeSocket($socketId, 'Invalid Packet');
                    continue;
                }

                if ($stream->getUnreadLength() > 0) {
                    $remains = substr($stream->getData(), $stream->getOffset());
                    $this->logger->debug('Still ' . strlen($remains) . ' bytes unread in ' . $pk->getName() . ': ' . bin2hex($remains));
                }

                if ($this->handler === null || !$pk->handle($this->handler, $socketId)) {
                    $this->unhandledPacketDebug($pk, $payload, 'Handler rejected');
                }
            } catch (PacketHandlingException|DataDecodeException $exception) {
                $this->closeSocket($socketId, $exception->getMessage());
            }
        }
    }

    /**
     * Sends a payload to the client
     */
    public function sendPayload(int $socketId, string $payload): void
    {
        if (($socket = $this->getSocket($socketId)) === null) {
            throw new PacketHandlingException('Socket with id (' . $socketId . ") doesn't exist.");
        }

        try {
            if (socket_write($socket, Binary::writeInt(strlen($payload)) . $payload) === false) {
                throw new PacketHandlingException('client disconnect');
            }
        } catch (ErrorException $exception) {
            throw PacketHandlingException::wrap($exception, 'client disconnect');
        }
    }

    /**
     * Encodes and sends a ProxyBoundPacket over TCP to the external proxy.
     *
     * @throws PacketHandlingException
     */
    public function sendProxyPacket(int $socketId, ProxyBoundPacket $pk): void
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

    private function onFullDataReceive(int $socketId, string $payload): void
    {
        try {
            $stream = new ByteBufferReader($payload);

            if (($pk = ProxyPacketPool::getInstance()->getPacket($payload)) === null) {
                throw new PacketHandlingException('Proxy packet does not exist');
            }

            if (!($pk instanceof ServerBoundPacket)) {
                throw new PacketHandlingException('Unexpected non-serverbound packet: ' . $pk->getName());
            }

            $handler = $this->socketTcpHandlers[$socketId] ?? null;
            $handlerActions = $this->socketTcpHandlerActions[$socketId] ?? null;

            $handlerAction = PacketHandlerAction::DISCARD_WITH_DEBUG;
            if ($handlerActions !== null && isset($handlerActions[$pk::class])) {
                $handlerAction = $handlerActions[$pk::class];
            }

            if ($handlerAction !== PacketHandlerAction::HANDLED) {
                if (!isset($this->authenticatedSockets[$socketId])) {
                    try {
                        $this->sendProxyPacket($socketId, DisconnectPacket::create('Unexpected packet before authentication'));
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
            } catch (PacketDecodeException|DataDecodeException $e) {
                $this->logger->debug('Closed socket with id(' . $socketId . ') because TCP packet was invalid: ' . $e->getMessage());
                $this->closeSocket($socketId, 'Invalid Packet');
                return;
            }

            if ($stream->getUnreadLength() > 0) {
                $remains = substr($stream->getData(), $stream->getOffset());
                $this->logger->debug('Still ' . strlen($remains) . ' bytes unread in ' . $pk->getName() . ': ' . bin2hex($remains));
            }

            if ($handler === null || !$pk->handle($handler, $socketId)) {
                $this->unhandledPacketDebug($pk, $payload, 'TCP handler rejected');
            }
        } catch (PacketHandlingException|DataDecodeException $e) {
            $this->logger->logException($e);
            $this->closeSocket($socketId, $e->getMessage());
        }
    }

    /**
     * @see NetworkSession::handleEncoded($payload)
     * @throws PacketHandlingException
     */
    public function handleCompressedBedrockBatch(int $socketId, string $payload): void
    {
        $this->getBatchPacketLimiter($socketId)->decrement();

        if (strlen($payload) < 1) {
            throw new PacketHandlingException("No bytes in payload");
        }

        $compressionType = ord($payload[0]);
        $compressed = substr($payload, 1);

        try {
            $decompressed = match ($compressionType) {
                CompressionAlgorithm::NONE->value => $compressed,
                CompressionAlgorithm::ZLIB->value => ZlibCompressor::getInstance()->decompress($compressed),
                CompressionAlgorithm::NONE->value - 1 => !function_exists('zstd_uncompress')
                    ? throw new DecompressionException("zstd extension is not loaded")
                    : (($d = zstd_uncompress($compressed)) === false ? throw new DecompressionException("Failed to decompress packet") : $d),
                default => throw new PacketHandlingException("Packet compressed with unexpected compression type $compressionType")
            };
        } catch (ErrorException|DecompressionException $e) {
            $this->logger->debug("Failed to decompress packet: " . base64_encode($compressed));
            throw PacketHandlingException::wrap($e, "Compressed packet batch decode error");
        }

        try {
            $stream = new ByteBufferReader($decompressed);
            $count = 0;
            foreach (PacketBatch::decodeRaw($stream) as $buffer) {
                $this->getGamePacketLimiter($socketId)->decrement();
                if (++$count > 100) {
                    throw new PacketHandlingException("Too many packets in batch");
                }
                $packet = PacketPool::getInstance()->getPacket($buffer);
                if ($packet === null) {
                    $this->logger->debug("Unknown packet: " . base64_encode($buffer));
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
                if (socket_getpeername($socket, $ip, $port)) {
                    $this->sockets[$socketId = $this->socketId++] = $socket;

                    $this->logger->debug('Socket(' . $socketId . ') accepted TCP connection from ' . $ip . ':' . $port . ', awaiting handshake');

                    socket_set_option($socket, SOL_SOCKET, SO_LINGER, ["l_onoff" => 1, "l_linger" => 0]);
                    socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, ["sec" => 4, "usec" => 0]);
                    socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ["sec" => 4, "usec" => 0]);

                    $this->unauthenticatedSinceMs[$socketId] = $this->getTimeMs();
                    $this->setSocketTcpHandler($socketId, $this->handshakeTcpHandler);
                } else {
                    $this->logger->debug('New socket request already disconnected: ' . socket_strerror(socket_last_error($this->serverSocket)));
                }
            } catch (ErrorException $exception) {
                $this->logger->debug('New socket request already disconnected: ' . socket_strerror(socket_last_error($this->serverSocket)));
            }
        }
    }

    private function onSocketReceive(int $socketId): void
    {
        $rawFrameData = null;

        try {
            if (isset($this->socketBuffer[$socketId])) {
                [$length, $buffer] = $this->socketBuffer[$socketId];

                $rawFrameData = $this->readBytes($socketId, $length, $buffer);
            } elseif (($rawFrameLength = $this->readBytes($socketId, 4)) !== null) {
                try {
                    $packetLength = Binary::readInt($rawFrameLength);
                } catch (BinaryDataException $exception) {
                    throw new SocketException('Not enough bytes to read', 0, $exception);
                }

                $this->socketBuffer[$socketId] = [
                    self::LENGTH_NEEDED => $packetLength,
                    self::BUFFER => '',
                ];

                $rawFrameData = $this->readBytes($socketId, $packetLength);
            }
        } catch (SocketException $exception) {
            $this->closeSocket($socketId, $exception->getMessage());
            $this->logger->debug('Socket(' . $socketId . ') returned ' . $exception->getMessage());
            return;
        }

        // A null frame data indicates that there is not enough bytes to read.
        if ($rawFrameData !== null) {
            unset($this->socketBuffer[$socketId]);
            $this->onFullDataReceive($socketId, $rawFrameData);
        }
    }

    private function readBytes(int $socketId, int $remainingLength, string $previousBuffer = ''): ?string
    {
        /** @var Socket $socket */
        $socket = $this->getSocket($socketId);

        $length = min(self::MAX_FRAME_LENGTH, $remainingLength);
        if (Utils::getOS() === Utils::OS_WINDOWS) {
            // Honestly I do not think this is a problem since we are not going to deploy
            // windows as our "production" nodes.
            $receivedLength = @socket_recv($socket, $buffer, $length, MSG_WAITALL);
        } else {
            $receivedLength = @socket_recv($socket, $buffer, $length, MSG_DONTWAIT);
        }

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
            return $previousBuffer . $buffer;
        }

        $this->socketBuffer[$socketId] = [
            self::LENGTH_NEEDED => $remainingLength - $receivedLength,
            self::BUFFER => $previousBuffer . $buffer,
        ];

        return null;
    }
}
