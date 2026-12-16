<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Unit\Exception;

use KaririCode\Exception\Category;
use KaririCode\Exception\ConfigurationException;
use KaririCode\Exception\DeadlineExceededException;
use KaririCode\Exception\NotFoundException;
use KaririCode\Exception\PermissionDeniedException;
use KaririCode\Exception\ProtocolException;
use KaririCode\Exception\ResourceExhaustedException;
use KaririCode\Exception\RuntimeException;
use KaririCode\Exception\UnauthenticatedException;
use KaririCode\Exception\ValidationException;
use KaririCode\Webhook\Exception\AddressRejectedException;
use KaririCode\Webhook\Exception\ConnectionFailedException;
use KaririCode\Webhook\Exception\DeliveryFailedException;
use KaririCode\Webhook\Exception\DeliveryTimeoutException;
use KaririCode\Webhook\Exception\EndpointGoneException;
use KaririCode\Webhook\Exception\EndpointThrottledException;
use KaririCode\Webhook\Exception\HttpProtocolException;
use KaririCode\Webhook\Exception\InvalidMessageException;
use KaririCode\Webhook\Exception\VerificationFailedException;
use KaririCode\Webhook\Exception\WebhookCode;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use KaririCode\Webhook\Exception\WebhookException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebhookCode::class)]
#[CoversClass(InvalidMessageException::class)]
#[CoversClass(WebhookConfigurationException::class)]
#[CoversClass(VerificationFailedException::class)]
#[CoversClass(AddressRejectedException::class)]
#[CoversClass(ConnectionFailedException::class)]
#[CoversClass(DeliveryTimeoutException::class)]
#[CoversClass(HttpProtocolException::class)]
#[CoversClass(DeliveryFailedException::class)]
#[CoversClass(EndpointThrottledException::class)]
#[CoversClass(EndpointGoneException::class)]
final class ExceptionsTest extends TestCase
{
    /** @return iterable<string, array{WebhookException, WebhookCode, class-string, string}> */
    public static function exceptions(): iterable
    {
        yield 'invalid id' => [InvalidMessageException::invalidId(), WebhookCode::InvalidId, ValidationException::class, 'A message id must be 1 to 256 printable ASCII characters without spaces or dots: the dot separates the parts of the signed content.'];
        yield 'invalid type' => [InvalidMessageException::invalidType(), WebhookCode::InvalidType, ValidationException::class, 'A message type must be 1 to 128 characters of dot-separated segments of letters, digits, underscores and hyphens, such as invoice.paid.'];
        yield 'invalid data' => [InvalidMessageException::invalidData('a list is not an object'), WebhookCode::InvalidData, ValidationException::class, 'The data must encode as a JSON object: a list is not an object.'];
        yield 'payload too large' => [InvalidMessageException::payloadTooLarge(1048576), WebhookCode::PayloadTooLarge, ValidationException::class, 'The payload exceeds 1048576 bytes; send a link to large content instead.'];
        yield 'invalid payload' => [InvalidMessageException::invalidPayload('it is not JSON'), WebhookCode::InvalidPayload, ValidationException::class, 'The payload is not a Standard Webhooks message: it is not JSON.'];
        yield 'invalid header' => [InvalidMessageException::invalidHeader("X\r\nY"), WebhookCode::InvalidHeader, ValidationException::class, 'Header "X\r\nY" must have a token name and a value on one line, without control characters.'];
        yield 'invalid secret' => [WebhookConfigurationException::invalidSecret(24, 64), WebhookCode::InvalidSecret, ConfigurationException::class, 'A secret must be whsec_ followed by the base64 of 24 to 64 random bytes.'];
        yield 'no secret' => [WebhookConfigurationException::noSecret(), WebhookCode::NoSecret, ConfigurationException::class, 'At least one secret is needed to sign or to verify.'];
        yield 'invalid URL' => [WebhookConfigurationException::invalidUrl('the scheme must be https'), WebhookCode::InvalidUrl, ConfigurationException::class, 'An endpoint URL must be https:// with a host, an optional port and an optional path and query: the scheme must be https.'];
        yield 'invalid range' => [WebhookConfigurationException::invalidRange(), WebhookCode::InvalidRange, ConfigurationException::class, 'An allowed range must be an IPv4 or IPv6 address, optionally followed by /prefix, such as 10.0.0.0/8 or fd00::/8.'];
        yield 'invalid timeout' => [WebhookConfigurationException::invalidTimeout(30.0), WebhookCode::InvalidTimeout, ConfigurationException::class, 'The timeout must be above 0 and at most 30 seconds.'];
        yield 'invalid tolerance' => [WebhookConfigurationException::invalidTolerance(3600), WebhookCode::InvalidTolerance, ConfigurationException::class, 'The tolerance must be 1 to 3600 seconds.'];
        yield 'invalid schedule' => [WebhookConfigurationException::invalidSchedule('the jitter must be 0 to 0.5'), WebhookCode::InvalidSchedule, ConfigurationException::class, 'The retry schedule is invalid: the jitter must be 0 to 0.5.'];
        yield 'invalid attempt' => [WebhookConfigurationException::invalidAttempt(10), WebhookCode::InvalidAttempt, ConfigurationException::class, 'The attempt must be 1 to 10, the attempts of the retry schedule.'];
        yield 'invalid CA file' => [WebhookConfigurationException::invalidCaFile(), WebhookCode::InvalidCaFile, ConfigurationException::class, 'The CA file must be a readable file of PEM certificates.'];
        yield 'missing header' => [VerificationFailedException::missingHeader('webhook-id'), WebhookCode::MissingHeader, UnauthenticatedException::class, 'Header "webhook-id" is missing.'];
        yield 'malformed header' => [VerificationFailedException::malformedHeader('webhook-timestamp'), WebhookCode::MalformedHeader, UnauthenticatedException::class, 'Header "webhook-timestamp" is malformed.'];
        yield 'timestamp too old' => [VerificationFailedException::timestampTooOld(300), WebhookCode::TimestampTooOld, UnauthenticatedException::class, 'The webhook timestamp is more than 300 seconds in the past.'];
        yield 'timestamp too new' => [VerificationFailedException::timestampTooNew(300), WebhookCode::TimestampTooNew, UnauthenticatedException::class, 'The webhook timestamp is more than 300 seconds in the future.'];
        yield 'no supported signature' => [VerificationFailedException::noSupportedSignature(), WebhookCode::NoSupportedSignature, UnauthenticatedException::class, 'The signature header holds no v1 signature.'];
        yield 'signature mismatch' => [VerificationFailedException::signatureMismatch(), WebhookCode::SignatureMismatch, UnauthenticatedException::class, 'No signature matches a secret: the payload, the id, the timestamp or the secret differs from what the sender signed.'];
        yield 'address rejected' => [AddressRejectedException::notPermitted(), WebhookCode::AddressRejected, PermissionDeniedException::class, 'The endpoint resolves to an address that is not public (loopback, private, link-local, multicast or reserved), and the address policy does not allow it.'];
        yield 'unresolved' => [ConnectionFailedException::unresolved(), WebhookCode::Unresolved, RuntimeException::class, 'The endpoint host does not resolve to an address.'];
        yield 'connect failed' => [ConnectionFailedException::connectFailed(111), WebhookCode::ConnectFailed, RuntimeException::class, 'Cannot connect to the endpoint (error 111).'];
        yield 'TLS failed' => [ConnectionFailedException::tlsFailed(), WebhookCode::TlsFailed, RuntimeException::class, 'The TLS handshake with the endpoint failed: the certificate must be valid for the host and signed by a trusted authority or the CA file.'];
        yield 'connection lost' => [ConnectionFailedException::connectionLost(), WebhookCode::ConnectionLost, RuntimeException::class, 'The endpoint closed the connection before the response head.'];
        yield 'timed out' => [DeliveryTimeoutException::after(15.0), WebhookCode::TimedOut, DeadlineExceededException::class, 'The endpoint did not answer within 15 seconds.'];
        yield 'timed out, a fraction' => [DeliveryTimeoutException::after(0.5), WebhookCode::TimedOut, DeadlineExceededException::class, 'The endpoint did not answer within 0.5 seconds.'];
        yield 'malformed response' => [HttpProtocolException::malformed('status line'), WebhookCode::MalformedResponse, ProtocolException::class, 'The response is not HTTP/1.1: malformed status line.'];
        yield 'response too large' => [HttpProtocolException::tooLarge(16384), WebhookCode::ResponseTooLarge, ProtocolException::class, 'The response head exceeds 16384 bytes.'];
        yield 'unsuccessful status' => [DeliveryFailedException::status(500), WebhookCode::UnsuccessfulStatus, RuntimeException::class, 'The endpoint answered HTTP 500.'];
        yield 'throttled' => [EndpointThrottledException::status(429), WebhookCode::Throttled, ResourceExhaustedException::class, 'The endpoint answered HTTP 429 and asks the sender to slow down.'];
        yield 'endpoint gone' => [EndpointGoneException::gone(), WebhookCode::EndpointGone, NotFoundException::class, 'The endpoint answered HTTP 410 Gone: disable it and stop sending.'];
    }

    /** @param class-string $family */
    #[Test]
    #[DataProvider('exceptions')]
    public function eachFailureCarriesItsCodeFamilyAndMessage(WebhookException $exception, WebhookCode $code, string $family, string $message): void
    {
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertInstanceOf($family, $exception);
        self::assertSame('[WH_' . $code->value . '] ' . $message, $exception->getMessage());
    }

    #[Test]
    public function everyCodeIsThrownByANamedConstructor(): void
    {
        $thrown = array_map(static fn(array $case): WebhookCode => $case[1], iterator_to_array(self::exceptions(), false));

        self::assertSame([], array_values(array_diff(array_map(static fn(WebhookCode $code): int => $code->value, WebhookCode::cases()), array_map(static fn(WebhookCode $code): int => $code->value, $thrown))));
    }

    #[Test]
    public function theStatusOfAnAnswerIsKept(): void
    {
        self::assertSame(503, DeliveryFailedException::status(503)->status);
        self::assertSame(504, EndpointThrottledException::status(504)->status);
    }

    #[Test]
    public function familiesTellWhetherARetryCanHelp(): void
    {
        self::assertSame(Category::Unauthenticated, Category::of(VerificationFailedException::signatureMismatch()));
        self::assertSame(Category::PermissionDenied, Category::of(AddressRejectedException::notPermitted()));
        self::assertSame(Category::ResourceExhausted, Category::of(EndpointThrottledException::status(429)));
        self::assertSame(Category::NotFound, Category::of(EndpointGoneException::gone()));
        self::assertSame(Category::DeadlineExceeded, Category::of(DeliveryTimeoutException::after(15.0)));
    }

    #[Test]
    public function theCodesSitInTheBlockOfThePrefix(): void
    {
        self::assertSame('WH', WebhookCode::prefix());
        self::assertSame([4100, 4199], [WebhookCode::block()->first, WebhookCode::block()->last]);
    }
}
