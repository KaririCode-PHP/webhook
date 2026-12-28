<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit;

use DateTimeImmutable;
use KaririCode\Webhook\Exception\NoSecretException;
use KaririCode\Webhook\Secret;
use KaririCode\Webhook\Signer;
use KaririCode\Webhook\WebhookMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Signer::class)]
final class SignerTest extends TestCase
{
    #[Test]
    public function headersSignIdTimestampAndPayloadAsTheReferenceVectorDoes(): void
    {
        $message = WebhookMessage::fromPayload('msg_p5jXN8AQM9LWM0D4loKWxJek', '{"type":"test","timestamp":"2021-02-25T15:02:10Z","data":{"test":2432232314}}');
        $headers = new Signer()->headers($message, new DateTimeImmutable('@1614265330'), Secret::fromString('whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw'));
        $expected = base64_encode(hash_hmac('sha256', 'msg_p5jXN8AQM9LWM0D4loKWxJek.1614265330.' . $message->payload, (string) base64_decode('MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', true), true));

        self::assertSame([
            'webhook-id' => 'msg_p5jXN8AQM9LWM0D4loKWxJek',
            'webhook-timestamp' => '1614265330',
            'webhook-signature' => 'v1,' . $expected,
        ], $headers);
    }

    #[Test]
    public function everySecretSignsSoARotatedEndpointStillVerifies(): void
    {
        $current = Secret::generate();
        $previous = Secret::generate();
        $message = WebhookMessage::create('ping', [], new DateTimeImmutable('@1700000000'), 'msg_1');
        $content = 'msg_1.1700000000.' . $message->payload;

        $headers = new Signer()->headers($message, new DateTimeImmutable('@1700000000'), $current, $previous);

        self::assertSame('v1,' . $current->sign($content) . ' v1,' . $previous->sign($content), $headers['webhook-signature']);
    }

    #[Test]
    public function theTimestampIsTheAttemptsNotTheEvents(): void
    {
        $message = WebhookMessage::create('ping', [], new DateTimeImmutable('2020-01-01 00:00:00 UTC'), 'msg_1');

        self::assertSame('1765886400', new Signer()->headers($message, new DateTimeImmutable('2025-12-16 12:00:00 UTC'), Secret::generate())['webhook-timestamp']);
    }

    #[Test]
    #[Group('fail-closed')]
    public function signingNeedsASecret(): void
    {
        $this->expectExceptionObject(NoSecretException::given());

        new Signer()->headers(WebhookMessage::create('ping', [], new DateTimeImmutable()), new DateTimeImmutable());
    }
}
