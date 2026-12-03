<?php

declare(strict_types=1);

namespace souhi\Transport;

use pmmp\thread\Thread as NativeThread;
use pmmp\thread\ThreadSafeArray;
use pocketmine\Server;
use pocketmine\snooze\SleeperHandlerEntry;
use pocketmine\thread\log\AttachableThreadSafeLogger;
use pocketmine\thread\NonThreadSafeValue;
use pocketmine\thread\Thread;
use pocketmine\thread\ThreadCrashException;
use pocketmine\utils\Utils;
use RuntimeException;
use Socket;
use function gc_enable;
use function ini_set;
use function socket_bind;
use function socket_create;
use function socket_last_error;
use function socket_listen;
use function socket_set_option;
use function socket_strerror;
use const AF_INET;
use const SO_RCVBUF;
use const SO_REUSEADDR;
use const SO_SNDBUF;
use const SOCK_STREAM;
use const SOL_SOCKET;
use const SOL_TCP;
use const TCP_NODELAY;

class TransportThread extends Thread
{
    /** @var AttachableThreadSafeLogger */
    private AttachableThreadSafeLogger $logger;
    /** @var bool */
    private bool $ready = false;

    /** @phpstan-var ThreadSafeArray<int, string> */
    private ThreadSafeArray $mainToThreadBuffer;
    /** @phpstan-var ThreadSafeArray<int, string> */
    private ThreadSafeArray $threadToMainBuffer;

    /** @var SleeperHandlerEntry */
    private SleeperHandlerEntry $sleeperEntry;
    /** @var Socket */
    private Socket $notifySocket;

    /** @var string */
    private string $serverIp;
    /** @var int */
    private int $serverPort;
    /** @phpstan-var NonThreadSafeValue<TransportConfig> */
    private NonThreadSafeValue $config;

    /**
     * @phpstan-param ThreadSafeArray<int, string> $mainToThreadBuffer
     * @phpstan-param ThreadSafeArray<int, string> $threadToMainBuffer
     */
    public function __construct(string $serverIp, int $serverPort, AttachableThreadSafeLogger $logger, ThreadSafeArray $mainToThreadBuffer, ThreadSafeArray $threadToMainBuffer, SleeperHandlerEntry $sleeperEntry, Socket $notifySocket, TransportConfig $config)
    {
        $this->serverIp = $serverIp;
        $this->serverPort = $serverPort;
        $this->logger = $logger;
        $this->notifySocket = $notifySocket;
        $this->config = new NonThreadSafeValue($config);

        $this->mainToThreadBuffer = $mainToThreadBuffer;
        $this->threadToMainBuffer = $threadToMainBuffer;

        $this->sleeperEntry = $sleeperEntry;

        $this->setClassLoaders([Server::getInstance()->getLoader()]);
    }

    public function shutdown(): void
    {
        $this->isKilled = true;
    }

    public function startAndWait(int $options = NativeThread::INHERIT_NONE): void
    {
        $this->start($options);
        $this->synchronized(function (): void {
            while (!$this->ready && !$this->isTerminated()) {
                $this->wait();
            }
        });
        $crashInfo = $this->getCrashInfo();
        if ($crashInfo !== null) {
            throw new ThreadCrashException("Proxy failed to start", $crashInfo);
        }
    }

    protected function onRun(): void
    {
        gc_enable();
        ini_set('display_errors', '1');
        ini_set('display_startup_errors', '1');
        ini_set('memory_limit', '512M');
        \GlobalLogger::set($this->logger);

        $config = $this->config->deserialize();
        $proxy = new TransportServer(
            $this->logger,
            $this->createServerSocket($config),
            $this->mainToThreadBuffer,
            $this->threadToMainBuffer,
            $this->sleeperEntry,
            $this->notifySocket,
            $config,
        );

        $this->synchronized(function (): void {
            $this->ready = true;
            $this->notify();
        });

        while (!$this->isKilled) {
            $proxy->runEventLoopIteration();
        }

        $proxy->waitShutdown();
    }

    private function createServerSocket(TransportConfig $config): Socket
    {
        $serverSocket = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);

        if ($serverSocket === false) {
            throw new RuntimeException("Failed to create socket: " . socket_strerror(socket_last_error()));
        }
        if (!socket_set_option($serverSocket, SOL_SOCKET, SO_REUSEADDR, 1)) {
            throw new RuntimeException("Failed to set option on socket: " . socket_strerror(socket_last_error($serverSocket)));
        }
        if (!socket_bind($serverSocket, $this->serverIp, $this->serverPort)) {
            throw new RuntimeException("Failed to bind to socket: " . socket_strerror(socket_last_error($serverSocket)));
        }
        if (!socket_listen($serverSocket, $config->getListenBacklog())) {
            throw new RuntimeException("Failed to listen to socket: " . socket_strerror(socket_last_error($serverSocket)));
        }
        if ($config->isTcpNoDelay() && !socket_set_option($serverSocket, SOL_TCP, TCP_NODELAY, 1)) {
            throw new RuntimeException("Failed to set option on socket: " . socket_strerror(socket_last_error($serverSocket)));
        }

        if (Utils::getOS() !== Utils::OS_MACOS) {
            if (!socket_set_option($serverSocket, SOL_SOCKET, SO_SNDBUF, $config->getSendBufferBytes()) || !socket_set_option($serverSocket, SOL_SOCKET, SO_RCVBUF, $config->getReceiveBufferBytes())) {
                throw new RuntimeException("Failed to set option on socket: " . socket_strerror(socket_last_error($serverSocket)));
            }
        }

        return $serverSocket;
    }
}
