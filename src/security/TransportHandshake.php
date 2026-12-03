<?php

declare(strict_types=1);

namespace souhi\Transport\security;

use RuntimeException;
use souhi\Transport\packet\HandshakePacket;
use souhi\Transport\packet\HandshakeResponsePacket;
use souhi\Transport\packet\ProtocolInfo;
use function chr;
use function hash_equals;
use function hash_hmac;
use function random_bytes;
use function strlen;

final class TransportHandshake
{
    private const NONCE_LENGTH = 16;
    private const PROOF_LENGTH = 32;
    private const PROTOCOL_LABEL = 'Transport/handshake/v2/';

    private const CLIENT_ROLE = 'client';
    private const SERVER_ROLE = 'server';

    public function __construct(
        private string $secretKey,
        private SessionKeyDeriver $keyDeriver = new SessionKeyDeriver()
    ) {
    }

    public function createClientHandshake(): HandshakePacket
    {
        $version = ProtocolInfo::PROTOCOL_VERSION;
        $capabilities = ProtocolInfo::CAPABILITY_ENCRYPTION;
        $clientNonce = random_bytes(self::NONCE_LENGTH);
        $proof = $this->generateProof(
            self::CLIENT_ROLE,
            $version,
            $capabilities,
            $clientNonce
        );

        return HandshakePacket::create(
            $version,
            $capabilities,
            $clientNonce,
            $proof
        );
    }

    public function isSupportedVersion(int $version): bool
    {
        return $version === ProtocolInfo::PROTOCOL_VERSION;
    }

    public function supportsEncryption(int $capabilities): bool
    {
        return ($capabilities & ProtocolInfo::CAPABILITY_ENCRYPTION) !== 0
            && ($capabilities & ~ProtocolInfo::CAPABILITY_ENCRYPTION) === 0;
    }

    public function hasValidClientNonce(string $clientNonce): bool
    {
        return strlen($clientNonce) === self::NONCE_LENGTH;
    }

    public function hasValidProof(HandshakePacket $packet): bool
    {
        if (strlen($packet->getProof()) !== self::PROOF_LENGTH) {
            return false;
        }

        $expectedProof = $this->generateProof(
            self::CLIENT_ROLE,
            $packet->getVersion(),
            $packet->getCapabilities(),
            $packet->getClientNonce()
        );

        return hash_equals($expectedProof, $packet->getProof());
    }

    public function createServerResponse(HandshakePacket $clientHandshake): HandshakeResponsePacket
    {
        $version = ProtocolInfo::PROTOCOL_VERSION;
        $capabilities = ProtocolInfo::CAPABILITY_ENCRYPTION;
        $serverNonce = random_bytes(self::NONCE_LENGTH);
        $proof = $this->generateProof(
            self::SERVER_ROLE,
            $version,
            $capabilities,
            $clientHandshake->getClientNonce(),
            $serverNonce
        );

        return HandshakeResponsePacket::create(
            $version,
            $capabilities,
            $clientHandshake->getClientNonce(),
            $serverNonce,
            $proof
        );
    }

    public function createEncryptionContext(HandshakePacket $clientHandshake, HandshakeResponsePacket $serverResponse): EncryptionContext
    {
        return $this->createContext($clientHandshake, $serverResponse, true);
    }

    private function createContext(HandshakePacket $clientHandshake, HandshakeResponsePacket $serverResponse, bool $serverRole): EncryptionContext
    {
        if ($serverResponse->getVersion() !== ProtocolInfo::PROTOCOL_VERSION || $serverResponse->getClientNonce() !== $clientHandshake->getClientNonce()) {
            throw new RuntimeException('Invalid Transport handshake response');
        }

        $keys = $this->keyDeriver->derive($this->secretKey, $clientHandshake->getClientNonce(), $serverResponse->getServerNonce());
        return $serverRole
            ? new EncryptionContext(new TransportCipher($keys['serverToClient'], EncryptionContext::SERVER_TO_CLIENT), new TransportCipher($keys['clientToServer'], EncryptionContext::CLIENT_TO_SERVER))
            : new EncryptionContext(new TransportCipher($keys['clientToServer'], EncryptionContext::CLIENT_TO_SERVER), new TransportCipher($keys['serverToClient'], EncryptionContext::SERVER_TO_CLIENT));
    }

    private function generateProof(string $role, int $version, int $capabilities, string ...$nonces): string
    {
        $message = self::PROTOCOL_LABEL
            . $role
            . pack('C', $version)
            . pack('C', $capabilities)
            . implode('', $nonces);

        return hash_hmac('sha256', $message, $this->secretKey, true);
    }

}
