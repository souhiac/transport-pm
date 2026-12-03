<?php

declare(strict_types=1);

namespace souhi\Transport\security;

use RuntimeException;
use function ord;
use function pack;
use function sodium_crypto_aead_chacha20poly1305_ietf_decrypt;
use function sodium_crypto_aead_chacha20poly1305_ietf_encrypt;
use function strlen;
use function substr;
use function unpack;

final class TransportCipher
{
    private const FRAME_MAGIC = "\x7e";
    private const FRAME_AAD = 'Transport/frame/v2';

    public function __construct(
        private string $key,
        private int $direction
    ) {
    }

    public function encrypt(string $payload, int $sequence): string
    {
        $sequenceBytes = pack('J', $sequence);
        $aad = self::FRAME_AAD . pack('C', $this->direction) . $sequenceBytes;
        $nonce = ($this->direction === EncryptionContext::CLIENT_TO_SERVER ? 'TRC2' : 'TRS2') . $sequenceBytes;
        $ciphertext = sodium_crypto_aead_chacha20poly1305_ietf_encrypt($payload, $aad, $nonce, $this->key);

        return self::FRAME_MAGIC . pack('C', $this->direction) . $sequenceBytes . $ciphertext;
    }

    public function decrypt(string $frame, int $expectedSequence): string
    {
        if (strlen($frame) < 26 || $frame[0] !== self::FRAME_MAGIC || ord($frame[1]) !== $this->direction) {
            throw new RuntimeException('Invalid encrypted Transport frame');
        }

        $sequenceBytes = substr($frame, 2, 8);
        $unpacked = unpack('Jsequence', $sequenceBytes);
        if ($unpacked === false) {
            throw new RuntimeException('Invalid Transport frame sequence');
        }
        $sequence = $unpacked['sequence'];
        if ($sequence !== $expectedSequence) {
            throw new RuntimeException('Unexpected Transport frame sequence');
        }

        $aad = self::FRAME_AAD . pack('C', $this->direction) . $sequenceBytes;
        $nonce = ($this->direction === EncryptionContext::CLIENT_TO_SERVER ? 'TRC2' : 'TRS2') . $sequenceBytes;
        $plaintext = sodium_crypto_aead_chacha20poly1305_ietf_decrypt(substr($frame, 10), $aad, $nonce, $this->key);
        if ($plaintext === false) {
            throw new RuntimeException('Transport frame authentication failed');
        }

        return $plaintext;
    }
}
