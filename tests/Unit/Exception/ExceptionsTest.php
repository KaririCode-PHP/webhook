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
use KaririCode\Webhook\Exception\ConnectFailedException;
use KaririCode\Webhook\Exception\ConnectionFailedException;
use KaririCode\Webhook\Exception\ConnectionLostException;
use KaririCode\Webhook\Exception\DeliveryFailedException;
use KaririCode\Webhook\Exception\DeliveryTimeoutException;
use KaririCode\Webhook\Exception\EndpointGoneException;
use KaririCode\Webhook\Exception\EndpointThrottledException;
use KaririCode\Webhook\Exception\HttpProtocolException;
use KaririCode\Webhook\Exception\InvalidAttemptException;
use KaririCode\Webhook\Exception\InvalidCaFileException;
use KaririCode\Webhook\Exception\InvalidDataException;
use KaririCode\Webhook\Exception\InvalidHeaderException;
use KaririCode\Webhook\Exception\InvalidIdException;
use KaririCode\Webhook\Exception\InvalidMessageException;
use KaririCode\Webhook\Exception\InvalidPayloadException;
use KaririCode\Webhook\Exception\InvalidRangeException;
use KaririCode\Webhook\Exception\InvalidScheduleException;
use KaririCode\Webhook\Exception\InvalidSecretException;
use KaririCode\Webhook\Exception\InvalidTimeoutException;
use KaririCode\Webhook\Exception\InvalidToleranceException;
use KaririCode\Webhook\Exception\InvalidTypeException;
use KaririCode\Webhook\Exception\InvalidUrlException;
use KaririCode\Webhook\Exception\MalformedHeaderException;
use KaririCode\Webhook\Exception\MalformedResponseException;
use KaririCode\Webhook\Exception\MissingHeaderException;
use KaririCode\Webhook\Exception\NoSecretException;
use KaririCode\Webhook\Exception\NoSupportedSignatureException;
use KaririCode\Webhook\Exception\PayloadTooLargeException;
use KaririCode\Webhook\Exception\ResponseTooLargeException;
use KaririCode\Webhook\Exception\SignatureMismatchException;
use KaririCode\Webhook\Exception\TimestampTooNewException;
use KaririCode\Webhook\Exception\TimestampTooOldException;
use KaririCode\Webhook\Exception\TlsFailedException;
use KaririCode\Webhook\Exception\UnresolvedHostException;
use KaririCode\Webhook\Exception\VerificationFailedException;
use KaririCode\Webhook\Exception\WebhookCode;
use KaririCode\Webhook\Exception\WebhookConfigurationException;
use KaririCode\Webhook\Exception\WebhookException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebhookCode::class)]
#[CoversClass(AddressRejectedException::class)]
#[CoversClass(ConnectFailedException::class)]
#[CoversClass(ConnectionLostException::class)]
#[CoversClass(DeliveryFailedException::class)]
#[CoversClass(DeliveryTimeoutException::class)]
#[CoversClass(EndpointGoneException::class)]
#[CoversClass(EndpointThrottledException::class)]
#[CoversClass(InvalidAttemptException::class)]
#[CoversClass(InvalidCaFileException::class)]
#[CoversClass(InvalidDataException::class)]
#[CoversClass(InvalidHeaderException::class)]
#[CoversClass(InvalidIdException::class)]
#[CoversClass(InvalidPayloadException::class)]
#[CoversClass(InvalidRangeException::class)]
#[CoversClass(InvalidScheduleException::class)]
#[CoversClass(InvalidSecretException::class)]
#[CoversClass(InvalidTimeoutException::class)]
#[CoversClass(InvalidToleranceException::class)]
#[CoversClass(InvalidTypeException::class)]
#[CoversClass(InvalidUrlException::class)]
#[CoversClass(MalformedHeaderException::class)]
#[CoversClass(MalformedResponseException::class)]
#[CoversClass(MissingHeaderException::class)]
#[CoversClass(NoSecretException::class)]
#[CoversClass(NoSupportedSignatureException::class)]
#[CoversClass(PayloadTooLargeException::class)]
#[CoversClass(ResponseTooLargeException::class)]
#[CoversClass(SignatureMismatchException::class)]
#[CoversClass(TimestampTooNewException::class)]
#[CoversClass(TimestampTooOldException::class)]
#[CoversClass(TlsFailedException::class)]
#[CoversClass(UnresolvedHostException::class)]
final class ExceptionsTest extends TestCase
{
    /** @return iterable<string, array{WebhookException, WebhookCode, class-string, string}> */
    public static function exceptions(): iterable
    {
        yield 'invalid id' => [InvalidIdException::malformed(), WebhookCode::InvalidId, ValidationException::class, 'A message id must be 1 to 256 printable ASCII characters without spaces or dots: the dot separates the parts of the signed content.'];
        yield 'invalid type' => [InvalidTypeException::malformed(), WebhookCode::InvalidType, ValidationException::class, 'A message type must be 1 to 128 characters of dot-separated segments of letters, digits, underscores and hyphens, such as invoice.paid.'];
        yield 'invalid data' => [InvalidDataException::notAnObject(), WebhookCode::InvalidData, ValidationException::class, 'The data must encode as a JSON object: a list is not an object.'];
        yield 'data JSON cannot encode' => [InvalidDataException::notEncodable(new \JsonException('Inf and NaN cannot be JSON encoded')), WebhookCode::InvalidData, ValidationException::class, 'The data must encode as a JSON object: JSON cannot encode it.'];
        yield 'payload too large' => [PayloadTooLargeException::beyond(1048576), WebhookCode::PayloadTooLarge, ValidationException::class, 'The payload exceeds 1048576 bytes; send a link to large content instead.'];
        yield 'payload not JSON' => [InvalidPayloadException::notJson(), WebhookCode::InvalidPayload, ValidationException::class, 'The payload is not a Standard Webhooks message: it is not JSON.'];
        yield 'payload not an object' => [InvalidPayloadException::notAnObject(), WebhookCode::InvalidPayload, ValidationException::class, 'The payload is not a Standard Webhooks message: it is not a JSON object.'];
        yield 'payload type not a string' => [InvalidPayloadException::typeNotAString(), WebhookCode::InvalidPayload, ValidationException::class, 'The payload is not a Standard Webhooks message: the type must be a string such as invoice.paid.'];
        yield 'payload data not an object' => [InvalidPayloadException::dataNotAnObject(), WebhookCode::InvalidPayload, ValidationException::class, 'The payload is not a Standard Webhooks message: the data must be a JSON object.'];
        yield 'payload timestamp malformed' => [InvalidPayloadException::timestampMalformed(), WebhookCode::InvalidPayload, ValidationException::class, 'The payload is not a Standard Webhooks message: the timestamp must be an ISO 8601 date-time such as 2022-11-03T20:26:10.344522Z.'];
        yield 'payload timestamp not a date' => [InvalidPayloadException::timestampNotADate(), WebhookCode::InvalidPayload, ValidationException::class, 'The payload is not a Standard Webhooks message: the timestamp names a date that does not exist.'];
        yield 'invalid header' => [InvalidHeaderException::named("X\r\nY"), WebhookCode::InvalidHeader, ValidationException::class, 'Header "X\r\nY" must have a token name and a value on one line, without control characters.'];
        yield 'invalid secret' => [InvalidSecretException::outOfRange(24, 64), WebhookCode::InvalidSecret, ConfigurationException::class, 'A secret must be whsec_ followed by the base64 of 24 to 64 random bytes.'];
        yield 'no secret' => [NoSecretException::given(), WebhookCode::NoSecret, ConfigurationException::class, 'At least one secret is needed to sign or to verify.'];
        yield 'URL too long' => [InvalidUrlException::tooLong(2048), WebhookCode::InvalidUrl, ConfigurationException::class, 'An endpoint URL must be https:// with a host, an optional port and an optional path and query: it is longer than 2048 bytes.'];
        yield 'URL not HTTPS' => [InvalidUrlException::notHttps(), WebhookCode::InvalidUrl, ConfigurationException::class, 'An endpoint URL must be https:// with a host, an optional port and an optional path and query: the scheme must be https.'];
        yield 'URL with credentials' => [InvalidUrlException::holdsCredentials(), WebhookCode::InvalidUrl, ConfigurationException::class, 'An endpoint URL must be https:// with a host, an optional port and an optional path and query: it must not hold credentials.'];
        yield 'URL path or query' => [InvalidUrlException::malformedPathOrQuery(), WebhookCode::InvalidUrl, ConfigurationException::class, 'An endpoint URL must be https:// with a host, an optional port and an optional path and query: the path and the query must be printable ASCII with valid percent-encoding, without a fragment.'];
        yield 'URL host' => [InvalidUrlException::malformedHost(), WebhookCode::InvalidUrl, ConfigurationException::class, 'An endpoint URL must be https:// with a host, an optional port and an optional path and query: the host must be a DNS name or an IP address.'];
        yield 'URL port' => [InvalidUrlException::portOutOfRange(), WebhookCode::InvalidUrl, ConfigurationException::class, 'An endpoint URL must be https:// with a host, an optional port and an optional path and query: the port must be 1 to 65535.'];
        yield 'invalid range' => [InvalidRangeException::malformed(), WebhookCode::InvalidRange, ConfigurationException::class, 'An allowed range must be an IPv4 or IPv6 address, optionally followed by /prefix, such as 10.0.0.0/8 or fd00::/8.'];
        yield 'invalid timeout' => [InvalidTimeoutException::outOfRange(30.0), WebhookCode::InvalidTimeout, ConfigurationException::class, 'The timeout must be above 0 and at most 30 seconds.'];
        yield 'invalid tolerance' => [InvalidToleranceException::outOfRange(3600), WebhookCode::InvalidTolerance, ConfigurationException::class, 'The tolerance must be 1 to 3600 seconds.'];
        yield 'schedule delay' => [InvalidScheduleException::delayOutOfRange(604800), WebhookCode::InvalidSchedule, ConfigurationException::class, 'The retry schedule is invalid: each delay must be 1 to 604800 seconds.'];
        yield 'schedule jitter' => [InvalidScheduleException::jitterOutOfRange(50), WebhookCode::InvalidSchedule, ConfigurationException::class, 'The retry schedule is invalid: the jitter must be 0 to 50 percent.'];
        yield 'invalid attempt' => [InvalidAttemptException::beyond(10), WebhookCode::InvalidAttempt, ConfigurationException::class, 'The attempt must be 1 to 10, the attempts of the retry schedule.'];
        yield 'invalid CA file' => [InvalidCaFileException::unreadable(), WebhookCode::InvalidCaFile, ConfigurationException::class, 'The CA file must be a readable file of PEM certificates.'];
        yield 'missing header' => [MissingHeaderException::named('webhook-id'), WebhookCode::MissingHeader, UnauthenticatedException::class, 'Header "webhook-id" is missing.'];
        yield 'malformed header' => [MalformedHeaderException::named('webhook-timestamp'), WebhookCode::MalformedHeader, UnauthenticatedException::class, 'Header "webhook-timestamp" is malformed.'];
        yield 'timestamp too old' => [TimestampTooOldException::beyond(300), WebhookCode::TimestampTooOld, UnauthenticatedException::class, 'The webhook timestamp is more than 300 seconds in the past.'];
        yield 'timestamp too new' => [TimestampTooNewException::beyond(300), WebhookCode::TimestampTooNew, UnauthenticatedException::class, 'The webhook timestamp is more than 300 seconds in the future.'];
        yield 'no supported signature' => [NoSupportedSignatureException::inHeader(), WebhookCode::NoSupportedSignature, UnauthenticatedException::class, 'The signature header holds no v1 signature.'];
        yield 'signature mismatch' => [SignatureMismatchException::noSecretMatches(), WebhookCode::SignatureMismatch, UnauthenticatedException::class, 'No signature matches a secret: the payload, the id, the timestamp or the secret differs from what the sender signed.'];
        yield 'address rejected' => [AddressRejectedException::notPermitted(), WebhookCode::AddressRejected, PermissionDeniedException::class, 'The endpoint resolves to an address that is not public (loopback, private, link-local, multicast or reserved), and the address policy does not allow it.'];
        yield 'unresolved' => [UnresolvedHostException::noAddress(), WebhookCode::Unresolved, RuntimeException::class, 'The endpoint host does not resolve to an address.'];
        yield 'connect failed' => [ConnectFailedException::withError(111), WebhookCode::ConnectFailed, RuntimeException::class, 'Cannot connect to the endpoint (error 111).'];
        yield 'TLS failed' => [TlsFailedException::handshake(), WebhookCode::TlsFailed, RuntimeException::class, 'The TLS handshake with the endpoint failed: the certificate must be valid for the host and signed by a trusted authority or the CA file.'];
        yield 'connection lost' => [ConnectionLostException::beforeResponse(), WebhookCode::ConnectionLost, RuntimeException::class, 'The endpoint closed the connection before the response head.'];
        yield 'timed out' => [DeliveryTimeoutException::after(15.0), WebhookCode::TimedOut, DeadlineExceededException::class, 'The endpoint did not answer within 15 seconds.'];
        yield 'timed out, a fraction' => [DeliveryTimeoutException::after(0.5), WebhookCode::TimedOut, DeadlineExceededException::class, 'The endpoint did not answer within 0.5 seconds.'];
        yield 'malformed status line' => [MalformedResponseException::statusLine(), WebhookCode::MalformedResponse, ProtocolException::class, 'The response is not HTTP/1.1: malformed status line.'];
        yield 'malformed status code' => [MalformedResponseException::statusCode(), WebhookCode::MalformedResponse, ProtocolException::class, 'The response is not HTTP/1.1: malformed status code.'];
        yield 'malformed header line' => [MalformedResponseException::headerLine(), WebhookCode::MalformedResponse, ProtocolException::class, 'The response is not HTTP/1.1: malformed header line.'];
        yield 'response too large' => [ResponseTooLargeException::beyond(16384), WebhookCode::ResponseTooLarge, ProtocolException::class, 'The response head exceeds 16384 bytes.'];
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
    public function whatVariesIsTypedData(): void
    {
        self::assertSame(1048576, PayloadTooLargeException::beyond(1048576)->limit);
        self::assertSame('X-Trace', InvalidHeaderException::named('X-Trace')->header);
        self::assertSame([24, 64], [InvalidSecretException::outOfRange(24, 64)->minimum, InvalidSecretException::outOfRange(24, 64)->maximum]);
        self::assertSame(2048, InvalidUrlException::tooLong(2048)->maximum);
        self::assertNull(InvalidUrlException::notHttps()->maximum);
        self::assertSame(30.0, InvalidTimeoutException::outOfRange(30.0)->maximum);
        self::assertSame(3600, InvalidToleranceException::outOfRange(3600)->maximum);
        self::assertSame([604800, 50], [InvalidScheduleException::delayOutOfRange(604800)->maximum, InvalidScheduleException::jitterOutOfRange(50)->maximum]);
        self::assertSame(8, InvalidAttemptException::beyond(8)->attempts);
        self::assertSame(['webhook-id', 'webhook-timestamp'], [MissingHeaderException::named('webhook-id')->header, MalformedHeaderException::named('webhook-timestamp')->header]);
        self::assertSame([300, 600], [TimestampTooOldException::beyond(300)->tolerance, TimestampTooNewException::beyond(600)->tolerance]);
        self::assertSame(111, ConnectFailedException::withError(111)->error);
        self::assertSame(16384, ResponseTooLargeException::beyond(16384)->limit);
        $cause = new \JsonException('Inf and NaN cannot be JSON encoded');
        self::assertSame($cause, InvalidDataException::notEncodable($cause)->getPrevious());
    }

    #[Test]
    public function aCatchOfTheNamesOf2xKeepsWorking(): void
    {
        self::assertInstanceOf(InvalidMessageException::class, InvalidPayloadException::notJson());
        self::assertInstanceOf(WebhookConfigurationException::class, InvalidUrlException::notHttps());
        self::assertInstanceOf(VerificationFailedException::class, SignatureMismatchException::noSecretMatches());
        self::assertInstanceOf(ConnectionFailedException::class, TlsFailedException::handshake());
        self::assertInstanceOf(HttpProtocolException::class, MalformedResponseException::statusLine());
        self::assertInstanceOf(WebhookException::class, EndpointGoneException::gone());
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
        self::assertSame(Category::Unauthenticated, Category::of(SignatureMismatchException::noSecretMatches()));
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
