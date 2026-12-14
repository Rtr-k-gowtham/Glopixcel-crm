<?php

declare(strict_types=1);

namespace App\Services\Integrations;

class TokenEncryptionService
{
    public function encrypt(?string $plainText): ?string
    {
        if ($plainText === null || $plainText === '') {
            return null;
        }

        $encrypter = service('encrypter');

        return base64_encode($encrypter->encrypt($plainText));
    }

    public function decrypt(?string $cipherText): ?string
    {
        if ($cipherText === null || $cipherText === '') {
            return null;
        }

        $raw = base64_decode($cipherText, true);
        if ($raw === false) {
            return null;
        }

        try {
            return service('encrypter')->decrypt($raw);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
