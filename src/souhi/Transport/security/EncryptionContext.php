<?php

declare(strict_types=1);

namespace souhi\Transport\security;

final class EncryptionContext
{
    public const CLIENT_TO_SERVER = 0;
    public const SERVER_TO_CLIENT = 1;

    private int $sendSequence = 0;
    private int $receiveSequence = 0;

    public function __construct(
        private TransportCipher $sendCipher,
        private TransportCipher $receiveCipher
    ) {
    }

    public function encrypt(string $payload): string
    {
        return $this->sendCipher->encrypt($payload, $this->sendSequence++);
    }

    public function decrypt(string $frame): string
    {
        $payload = $this->receiveCipher->decrypt($frame, $this->receiveSequence);
        ++$this->receiveSequence;
        return $payload;
    }
}
