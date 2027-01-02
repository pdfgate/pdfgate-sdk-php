<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * One page of webhooks returned by the list webhooks endpoint, newest
 * first.
 */
class ListWebhooksResponse
{
    /** @var list<WebhookResponse> */
    private $webhooks;

    /** @var bool */
    private $hasMore;

    /**
     * @param list<WebhookResponse> $webhooks
     */
    public function __construct(array $webhooks, bool $hasMore)
    {
        $this->webhooks = $webhooks;
        $this->hasMore = $hasMore;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        if (!array_key_exists('webhooks', $payload) || !is_array($payload['webhooks'])) {
            throw new TransportException('Expected "webhooks" to be an array in list webhooks response.');
        }

        $webhooks = array();
        foreach ($payload['webhooks'] as $webhookPayload) {
            if (!is_array($webhookPayload)) {
                throw new TransportException('Expected each webhook response to be an object.');
            }

            $webhooks[] = WebhookResponse::fromArray($webhookPayload);
        }

        if (!array_key_exists('hasMore', $payload)) {
            throw new TransportException('Missing "hasMore" in list webhooks response.');
        }

        return new self($webhooks, (bool) $payload['hasMore']);
    }

    /**
     * The webhooks of the page, without their secret.
     *
     * @return list<WebhookResponse>
     */
    public function getWebhooks(): array
    {
        return $this->webhooks;
    }

    /**
     * Whether more webhooks follow the last one of this page. When true,
     * send the ID of the last webhook as startingAfter to get the next
     * page.
     */
    public function hasMore(): bool
    {
        return $this->hasMore;
    }
}
