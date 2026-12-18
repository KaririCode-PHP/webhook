<?php

declare(strict_types=1);

namespace KaririCode\Webhook;

use KaririCode\Webhook\Exception\InvalidSecretException;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * The key an endpoint shares with its sender: 24 to 64 random bytes,
 * written as whsec_ followed by their base64. It signs content with
 * HMAC-SHA256, and its bytes leave the object only through reveal(), so a
 * dump, a log or a stack trace never shows them.
 *
 * Preconditions: fromString() takes whsec_ and base64 (the prefix may be
 * left out, as some providers show the secret without it) of 24 to 64
 * bytes; generate() draws from the CSPRNG of PHP.
 *
 * Thread-safety: immutable.
 *
 * Side effects: generate() reads random bytes; the other methods have none.
 *
 * Example:
 *
 *     $secret = Secret::generate();             // 32 random bytes
 *     $stored = $secret->reveal();              // "whsec_...", shown once to the endpoint's owner
 *     Secret::fromString($stored)->sign('msg_1.1700000000.{}');   // base64 HMAC-SHA256
 *     print_r($secret);                         // the class name, never the bytes
 *
 * References: Standard Webhooks, "Signature scheme" (symmetric secrets of 24
 * to 64 bytes, whsec_ prefix); RFC 2104 (HMAC); OWASP ASVS 5.0 V11.2.3,
 * V11.4.1 and V11.5.1; PHP manual, SensitiveParameterValue; ADR-001.
 *
 * @see https://github.com/standard-webhooks/standard-webhooks/blob/main/spec/standard-webhooks.md
 *
 * @api
 */
final readonly class Secret
{
    public const string PREFIX = 'whsec_';

    public const int MIN_BYTES = 24;

    public const int MAX_BYTES = 64;

    public const int DEFAULT_BYTES = 32;

    private const string BASE64 = '/\A[A-Za-z0-9+\/]+={0,2}\z/';

    private function __construct(private SensitiveParameterValue $key) {}

    /**
     * A secret as the sender shows it: whsec_ and base64, with or without the prefix.
     *
     * @throws WebhookConfigurationException when it is not base64 of 24 to 64 bytes
     */
    public static function fromString(#[SensitiveParameter] string $secret): self
    {
        $encoded = str_starts_with($secret, self::PREFIX) ? substr($secret, strlen(self::PREFIX)) : $secret;
        $bytes = preg_match(self::BASE64, $encoded) === 1 ? base64_decode($encoded, true) : false;

        if ($bytes === false) {
            throw InvalidSecretException::outOfRange(self::MIN_BYTES, self::MAX_BYTES);
        }

        return self::fromBytes($bytes);
    }

    /**
     * A secret from its raw bytes, such as a key from a vault.
     *
     * @throws WebhookConfigurationException when it is not 24 to 64 bytes long
     */
    public static function fromBytes(#[SensitiveParameter] string $bytes): self
    {
        if (strlen($bytes) < self::MIN_BYTES || strlen($bytes) > self::MAX_BYTES) {
            throw InvalidSecretException::outOfRange(self::MIN_BYTES, self::MAX_BYTES);
        }

        return new self(new SensitiveParameterValue($bytes));
    }

    /**
     * A new secret of random bytes from the CSPRNG of PHP.
     *
     * @throws WebhookConfigurationException when the length is not 24 to 64 bytes
     */
    public static function generate(int $bytes = self::DEFAULT_BYTES): self
    {
        if ($bytes < self::MIN_BYTES || $bytes > self::MAX_BYTES) {
            throw InvalidSecretException::outOfRange(self::MIN_BYTES, self::MAX_BYTES);
        }

        return new self(new SensitiveParameterValue(random_bytes($bytes)));
    }

    /** The secret as whsec_ and base64, to store it or to show it once to the endpoint's owner. */
    public function reveal(): string
    {
        return self::PREFIX . base64_encode(self::bytes($this->key->getValue()));
    }

    /** The base64 HMAC-SHA256 of the content under this secret. */
    public function sign(string $content): string
    {
        return base64_encode(hash_hmac('sha256', $content, self::bytes($this->key->getValue()), true));
    }

    /** The bytes as the factories stored them: always a string. */
    private static function bytes(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
