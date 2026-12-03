<?php

declare(strict_types=1);

namespace souhi\Transport\security;

use function hash_hkdf;
use function str_repeat;

final class SessionKeyDeriver
{
    /** @return array{clientToServer: string, serverToClient: string} */
    public function derive(string $secretKey, string $clientNonce, string $serverNonce): array
    {
        $sessionKey = hash_hkdf('sha256', $secretKey, 32, 'Transport/session/v2', $clientNonce . $serverNonce);

        return [
            'clientToServer' => $this->deriveDirection($sessionKey, 'Transport/c2s/v2'),
            'serverToClient' => $this->deriveDirection($sessionKey, 'Transport/s2c/v2'),
        ];
    }

    private function deriveDirection(string $sessionKey, string $info): string
    {
        return hash_hkdf('sha256', $sessionKey, 32, $info, str_repeat("\0", 32));
    }
}
