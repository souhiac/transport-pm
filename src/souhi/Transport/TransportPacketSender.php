<?php

declare(strict_types=1);


namespace souhi\Transport;


use souhi\Transport\packet\ForwardPacket;
use pocketmine\network\mcpe\PacketSender;
use pocketmine\network\mcpe\protocol\types\CompressionAlgorithm;

class TransportPacketSender implements PacketSender
{

    /** @var int */
    private int $socketId;
    /** @var NetworkInterface */
    private NetworkInterface $handler;

    /** @var bool */
    private bool $closed = false;

    public function __construct(int $socketId, NetworkInterface $handler)
    {
        $this->socketId = $socketId;
        $this->handler = $handler;
    }

    public function send(string $payload, bool $immediate, ?int $receiptId): void
    {
        if (!$this->closed) {
            $this->handler->putPacket($this->socketId, ForwardPacket::create($this->normalizeBatch($payload)), $receiptId);
        }
    }

    private function normalizeBatch(string $payload): string
    {
        if ($payload !== '') {
            $compressionHeader = ord($payload[0]);
            if ($compressionHeader === CompressionAlgorithm::ZLIB->value || $compressionHeader === CompressionAlgorithm::NONE->value) {
                return $payload;
            }
        }

        // NetworkSession sends NetworkSettings before enabling compression. Transport always exposes
        // the Bedrock compression header to Waterdog, so mark this early batch as uncompressed.
        return chr(CompressionAlgorithm::NONE->value) . $payload;
    }

    public function close(string $reason = "unknown reason"): void
    {
        if (!$this->closed) {
            $this->closed = true;

            // We don't need to call onClientDisconnect() when player is already being kicked by the server.
            $this->handler->close($this->socketId, $reason, false, true);
        }
    }
}
