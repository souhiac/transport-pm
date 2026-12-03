<?php

declare(strict_types=1);

namespace souhi\Transport;

use ErrorException;
use pocketmine\network\PacketHandlingException;
use Socket;
use souhi\Transport\handler\PacketHandler;
use souhi\Transport\handler\PacketHandlerAction;
use souhi\Transport\security\EncryptionContext;
use function max;
use function min;
use function socket_write;
use function socket_last_error;
use function strlen;
use function substr;
use const SOCKET_EWOULDBLOCK;

/**
 * Owns all mutable state belonging to one TCP transport connection.
 *
 * Instances are confined to the transport thread. Keeping this state together
 * prevents a partially closed connection from leaving stale parallel arrays
 * behind in the event loop.
 */
final class TransportConnection
{
    public const MAX_OUTBOUND_QUEUE_BYTES = 4_194_304;
    public const MAX_READ_BYTES_PER_CYCLE = 262_144;

    private int $remainingFrameLength = 0;
    private string $frameBuffer = '';
    private string $headerBuffer = '';
    private int $cycleReadBytes = 0;
    private int $cycleFrameCount = 0;
    private bool $authenticated = false;
    private int $acceptedAtMs;
    private ?int $lastPingSentMs = null;
    private ?int $pendingPingTimestampMs = null;
    private ?EncryptionContext $encryptionContext = null;
    private ?PacketHandler $handler = null;
    /** @var array<class-string, PacketHandlerAction> */
    private array $handlerActions = [];
    /** @var array<int, array{payload: string, offset: int}> */
    private array $outboundQueue = [];
    private int $nextOutboundId = 0;
    private int $queuedOutboundBytes = 0;
    private int $maxReadBytesPerCycle;
    private int $maxOutboundQueueBytes;

    public function __construct(
        private int $id,
        private Socket $socket,
        private string $remoteIp,
        private int $remotePort,
        int $acceptedAtMs,
        int $maxReadBytesPerCycle,
        int $maxOutboundQueueBytes
    ) {
        $this->acceptedAtMs = $acceptedAtMs;
        $this->maxReadBytesPerCycle = $maxReadBytesPerCycle;
        $this->maxOutboundQueueBytes = $maxOutboundQueueBytes;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getSocket(): Socket
    {
        return $this->socket;
    }

    public function getRemoteIp(): string
    {
        return $this->remoteIp;
    }

    public function getRemotePort(): int
    {
        return $this->remotePort;
    }

    public function getAcceptedAtMs(): int
    {
        return $this->acceptedAtMs;
    }

    public function beginCycle(): void
    {
        $this->cycleReadBytes = 0;
        $this->cycleFrameCount = 0;
    }

    public function getRemainingReadBudget(): int
    {
        return max(0, $this->maxReadBytesPerCycle - $this->cycleReadBytes);
    }

    public function recordRead(int $bytes): void
    {
        $this->cycleReadBytes += $bytes;
    }

    public function getCycleFrameCount(): int
    {
        return $this->cycleFrameCount;
    }

    public function recordFrame(): void
    {
        ++$this->cycleFrameCount;
    }

    public function getRemainingFrameLength(): int
    {
        return $this->remainingFrameLength;
    }

    public function getFrameBuffer(): string
    {
        return $this->frameBuffer;
    }

    public function setPartialFrame(int $remainingLength, string $buffer): void
    {
        $this->remainingFrameLength = $remainingLength;
        $this->frameBuffer = $buffer;
    }

    public function clearPartialFrame(): void
    {
        $this->remainingFrameLength = 0;
        $this->frameBuffer = '';
    }

    public function getHeaderBuffer(): string
    {
        return $this->headerBuffer;
    }

    public function setHeaderBuffer(string $buffer): void
    {
        $this->headerBuffer = $buffer;
    }

    public function clearHeaderBuffer(): void
    {
        $this->headerBuffer = '';
    }

    public function isAuthenticated(): bool
    {
        return $this->authenticated;
    }

    public function markAuthenticated(): void
    {
        $this->authenticated = true;
    }

    public function getLastPingSentMs(): ?int
    {
        return $this->lastPingSentMs;
    }

    public function setLastPingSentMs(int $timestampMs): void
    {
        $this->lastPingSentMs = $timestampMs;
    }

    public function getPendingPingTimestampMs(): ?int
    {
        return $this->pendingPingTimestampMs;
    }

    public function setPendingPingTimestampMs(?int $timestampMs): void
    {
        $this->pendingPingTimestampMs = $timestampMs;
    }

    public function getEncryptionContext(): ?EncryptionContext
    {
        return $this->encryptionContext;
    }

    public function setEncryptionContext(EncryptionContext $encryptionContext): void
    {
        $this->encryptionContext = $encryptionContext;
    }

    public function getHandler(): ?PacketHandler
    {
        return $this->handler;
    }

    /** @param array<class-string, PacketHandlerAction> $actions */
    public function setHandler(PacketHandler $handler, array $actions): void
    {
        $this->handler = $handler;
        $this->handlerActions = $actions;
    }

    /** @return array<class-string, PacketHandlerAction> */
    public function getHandlerActions(): array
    {
        return $this->handlerActions;
    }

    public function enqueueFrame(string $frame): void
    {
        $frameLength = strlen($frame);
        if ($frameLength > $this->maxOutboundQueueBytes || $this->queuedOutboundBytes + $frameLength > $this->maxOutboundQueueBytes) {
            throw new PacketHandlingException('Outbound queue is full');
        }

        $this->outboundQueue[$this->nextOutboundId++] = ['payload' => $frame, 'offset' => 0];
        $this->queuedOutboundBytes += $frameLength;
    }

    public function hasPendingWrites(): bool
    {
        return $this->queuedOutboundBytes > 0;
    }

    /**
     * Flushes as much as the kernel accepts without waiting for the socket.
     *
     * @throws PacketHandlingException
     */
    public function flushWrites(): void
    {
        foreach ($this->outboundQueue as $queueId => &$entry) {
            $remaining = substr($entry['payload'], $entry['offset']);
            try {
                $written = socket_write($this->socket, $remaining, strlen($remaining));
            } catch (ErrorException $exception) {
                throw PacketHandlingException::wrap($exception, 'client disconnect');
            }
            if ($written === false) {
                if (socket_last_error($this->socket) === SOCKET_EWOULDBLOCK) {
                    return;
                }
                throw new PacketHandlingException('client disconnect');
            }
            if ($written === 0) {
                throw new PacketHandlingException('client disconnect');
            }

            $entry['offset'] += $written;
            $this->queuedOutboundBytes -= $written;
            if ($entry['offset'] >= strlen($entry['payload'])) {
                unset($this->outboundQueue[$queueId]);
            } else {
                break;
            }
        }
        unset($entry);
    }
}
