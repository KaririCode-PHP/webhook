<?php

declare(strict_types=1);

namespace KaririCode\Webhook\Tests\Support;

use KaririCode\Webhook\Core\Delivery\Sender;
use KaririCode\Webhook\Core\Delivery\WebhookRequest;
use KaririCode\Webhook\Core\Delivery\WebhookResponse;
use Override;
use RuntimeException;
use Throwable;

/** A sender that answers from a script, a response or a failure per attempt, and keeps the requests. */
final class ScriptedSender implements Sender
{
    /** @var list<WebhookRequest> */
    public array $requests = [];

    /** @var list<WebhookResponse|Throwable> */
    private array $script;

    public function __construct(WebhookResponse|Throwable ...$script)
    {
        $this->script = array_values($script);
    }

    #[Override]
    public function send(WebhookRequest $request): WebhookResponse
    {
        $this->requests[] = $request;
        $next = $this->script[count($this->requests) - 1] ?? throw new RuntimeException('The script has no answer for this attempt.');

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }
}
