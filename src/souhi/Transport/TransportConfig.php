<?php

declare(strict_types=1);

namespace souhi\Transport;

use pocketmine\utils\Config;
use function max;
use function min;

final class TransportConfig
{
    public function __construct(
        private string $secretKey,
        private int $handshakeTimeout,
        private int $maxFrameBytes,
        private int $maxDecompressedBatchBytes,
        private int $maxPacketsPerBatch,
        private int $maxFramesPerCycle,
        private int $maxReadBytesPerCycle,
        private int $outboundQueueBytes,
        private int $pingIntervalMs,
        private int $pingTimeoutMs,
        private int $selectTimeoutSeconds,
        private int $listenBacklog,
        private int $sendBufferBytes,
        private int $receiveBufferBytes,
        private int $maxConnections,
        private bool $tcpNoDelay
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        return new self(
            (string) $config->get('secret-key', ''),
            self::boundedInt($config, 'handshake-timeout', 5, 1, 120),
            self::boundedInt($config, 'max-frame-bytes', 2_097_152, 1_024, 16_777_216),
            self::boundedInt($config, 'max-decompressed-batch-bytes', 2_097_152, 1_024, 16_777_216),
            self::boundedInt($config, 'max-packets-per-batch', 100, 1, 10_000),
            self::boundedInt($config, 'max-frames-per-cycle', 16, 1, 1_024),
            self::boundedInt($config, 'max-read-bytes-per-cycle', 262_144, 4_096, 16_777_216),
            self::boundedInt($config, 'outbound-queue-bytes', 4_194_304, 4_096, 67_108_864),
            self::boundedInt($config, 'ping-interval-ms', 2_000, 250, 300_000),
            self::boundedInt($config, 'ping-timeout-ms', 10_000, 500, 600_000),
            self::boundedInt($config, 'select-timeout-seconds', 1, 0, 10),
            self::boundedInt($config, 'listen-backlog', 128, 1, 4_096),
            self::boundedInt($config, 'tcp-send-buffer-bytes', 8_388_608, 4_096, 67_108_864),
            self::boundedInt($config, 'tcp-receive-buffer-bytes', 8_388_608, 4_096, 67_108_864),
            self::boundedInt($config, 'max-connections', 1_024, 1, 100_000),
            (bool) $config->get('tcp-no-delay', true)
        );
    }

    private static function boundedInt(Config $config, string $key, int $default, int $minimum, int $maximum): int
    {
        return min($maximum, max($minimum, (int) $config->get($key, $default)));
    }

    public function getSecretKey(): string
    {
        return $this->secretKey;
    }

    public function getHandshakeTimeout(): int
    {
        return $this->handshakeTimeout;
    }

    public function getMaxFrameBytes(): int
    {
        return $this->maxFrameBytes;
    }

    public function getMaxDecompressedBatchBytes(): int
    {
        return $this->maxDecompressedBatchBytes;
    }

    public function getMaxPacketsPerBatch(): int
    {
        return $this->maxPacketsPerBatch;
    }

    public function getMaxFramesPerCycle(): int
    {
        return $this->maxFramesPerCycle;
    }

    public function getMaxReadBytesPerCycle(): int
    {
        return $this->maxReadBytesPerCycle;
    }

    public function getOutboundQueueBytes(): int
    {
        return $this->outboundQueueBytes;
    }

    public function getPingIntervalMs(): int
    {
        return $this->pingIntervalMs;
    }

    public function getPingTimeoutMs(): int
    {
        return $this->pingTimeoutMs;
    }

    public function getSelectTimeoutSeconds(): int
    {
        return $this->selectTimeoutSeconds;
    }

    public function getListenBacklog(): int
    {
        return $this->listenBacklog;
    }

    public function getSendBufferBytes(): int
    {
        return $this->sendBufferBytes;
    }

    public function getReceiveBufferBytes(): int
    {
        return $this->receiveBufferBytes;
    }

    public function getMaxConnections(): int
    {
        return $this->maxConnections;
    }

    public function isTcpNoDelay(): bool
    {
        return $this->tcpNoDelay;
    }
}
