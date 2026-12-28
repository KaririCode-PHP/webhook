<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Exception;

use KaririCode\Exception\ErrorCode;
use Throwable;

/**
 * Marks every exception kariricode/webhook throws, so a caller can catch the
 * package's failures in one clause and read their code. Each exception also
 * belongs to one family of kariricode/exception, which tells whether a retry
 * can help: Validation, Configuration and Unauthenticated failures need a
 * change first, Runtime, DeadlineExceeded and ResourceExhausted failures may
 * pass on their own, and NotFound and PermissionDenied ones will not.
 *
 * Preconditions: implemented only by this package's exceptions; each
 * carries a WebhookCode.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Webhook\Exception\WebhookCode;
 * use KaririCode\Webhook\Exception\WebhookException;
 * use KaririCode\Webhook\Secret;
 * use KaririCode\Webhook\Verifier;
 *
 * try {
 *     new Verifier([Secret::generate()])->verify('{}', []);
 * } catch (WebhookException $refused) {
 *     assert($refused->errorCode === WebhookCode::MissingHeader);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: kariricode/exception ErrorCode; ADR-007.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
interface WebhookException extends Throwable
{
    public ErrorCode $errorCode { get; }
}
