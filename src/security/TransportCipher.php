<?php

declare(strict_types=1);

namespace souhi\Transport\security;

use RuntimeException;
use const OPENSSL_RAW_DATA;
use function openssl_decrypt;
use function openssl_encrypt;
use function ord;
use function pack;
use function strlen;
use function substr;
use function unpack;

final class TransportCipher
{
    private const FRAME_MAGIC = "\x7e";
    private const FRAME_AAD = 'Transport/frame/v2';
    private const CIPHER = 'chacha20-poly1305';
    private const TAG_LENGTH = 16;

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
        $tag = '';
        $ciphertext = openssl_encrypt($payload, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, self::TAG_LENGTH);
        if ($ciphertext === false) {
            throw new RuntimeException('Transport frame encryption failed');
        }

        return self::FRAME_MAGIC . pack('C', $this->direction) . $sequenceBytes . $ciphertext . $tag;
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
        $body = substr($frame, 10);
        if (strlen($body) < self::TAG_LENGTH) {
            throw new RuntimeException('Invalid encrypted Transport frame');
        }
        $ciphertext = substr($body, 0, -self::TAG_LENGTH);
        $tag = substr($body, -self::TAG_LENGTH);
        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
        if ($plaintext === false) {
            throw new RuntimeException('Transport frame authentication failed');
        }

        return $plaintext;
    }
}
