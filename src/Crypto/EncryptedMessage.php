<?php
declare(strict_types=1);

namespace Gemvc\Helper\Crypto;

use InvalidArgumentException;

/** Detached AEAD bytes. No transport-specific encoding or metadata. */
final readonly class EncryptedMessage
{
    public function __construct(
        public string $ciphertext,
        public string $nonce,
        public string $tag,
    ) {
        if (strlen($nonce) !== 12 || strlen($tag) !== 16) {
            throw new InvalidArgumentException('Invalid AEAD metadata.');
        }
    }

}
