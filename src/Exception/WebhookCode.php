<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;
use Override;

/**
 * The error codes of kariricode/webhook, block 4100–4199 under the prefix
 * WH in the registry of kariricode/exception. A code names one rule, so a
 * log or a test reads it without parsing the message.
 *
 *     4100–4119  a message and its request: the id, the type, the data,
 *                the size, a payload read back, a request header
 *     4120–4139  the configuration: secrets, the endpoint URL, address
 *                ranges, the timeout, the tolerance, the retry schedule,
 *                the attempt number, the CA file
 *     4140–4159  verification: a missing or malformed header, a timestamp
 *                outside the tolerance, no signature or no match
 *     4160–4179  the HTTP exchange: a refused address, the name, the
 *                connection, TLS, the deadline, the response head
 *     4180–4199  the endpoint's answer: an unsuccessful status, a request
 *                to slow down, an endpoint that is gone
 *
 * Preconditions: codes are stable API (registry rule 4): a retired code is
 * never reused.
 *
 * Thread-safety: an enum case is immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Exception\WebhookCode;
 *
 * assert(WebhookCode::from(4145) === WebhookCode::SignatureMismatch);
 * assert(WebhookCode::prefix() === 'WH');
 * ```
 *
 * References: kariricode/exception CODE-BLOCKS.md (4100–4199, WH); ADR-007.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
enum WebhookCode: int implements ErrorCode
{
    case InvalidId = 4100;
    case InvalidType = 4101;
    case InvalidData = 4102;
    case PayloadTooLarge = 4103;
    case InvalidPayload = 4104;
    case InvalidHeader = 4105;
    case InvalidSecret = 4120;
    case NoSecret = 4121;
    case InvalidUrl = 4122;
    case InvalidRange = 4123;
    case InvalidTimeout = 4124;
    case InvalidTolerance = 4125;
    case InvalidSchedule = 4126;
    case InvalidAttempt = 4127;
    case InvalidCaFile = 4128;
    case MissingHeader = 4140;
    case MalformedHeader = 4141;
    case TimestampTooOld = 4142;
    case TimestampTooNew = 4143;
    case NoSupportedSignature = 4144;
    case SignatureMismatch = 4145;
    case AddressRejected = 4160;
    case Unresolved = 4161;
    case ConnectFailed = 4162;
    case TlsFailed = 4163;
    case ConnectionLost = 4164;
    case TimedOut = 4165;
    case MalformedResponse = 4166;
    case ResponseTooLarge = 4167;
    case UnsuccessfulStatus = 4180;
    case Throttled = 4181;
    case EndpointGone = 4182;

    #[Override]
    public static function prefix(): string
    {
        return 'WH';
    }

    #[Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(4100, 4199);
    }
}
