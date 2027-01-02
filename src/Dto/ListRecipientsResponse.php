<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * One page of recipients returned by the list recipients endpoint, newest
 * first.
 */
class ListRecipientsResponse
{
    /** @var list<PdfGateRecipient> */
    private $recipients;

    /** @var bool */
    private $hasMore;

    /**
     * @param list<PdfGateRecipient> $recipients
     */
    public function __construct(array $recipients, bool $hasMore)
    {
        $this->recipients = $recipients;
        $this->hasMore = $hasMore;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        if (!array_key_exists('recipients', $payload) || !is_array($payload['recipients'])) {
            throw new TransportException('Expected "recipients" to be an array in list recipients response.');
        }

        $recipients = array();
        foreach ($payload['recipients'] as $recipientPayload) {
            if (!is_array($recipientPayload)) {
                throw new TransportException('Expected each recipient response to be an object.');
            }

            $recipients[] = PdfGateRecipient::fromArray($recipientPayload);
        }

        if (!array_key_exists('hasMore', $payload)) {
            throw new TransportException('Missing "hasMore" in list recipients response.');
        }

        return new self($recipients, (bool) $payload['hasMore']);
    }

    /**
     * The recipients of the page, without the image of a stored signature.
     *
     * @return list<PdfGateRecipient>
     */
    public function getRecipients(): array
    {
        return $this->recipients;
    }

    /**
     * Whether more recipients follow the last one of this page. When true,
     * send the ID of the last recipient as startingAfter to get the next
     * page.
     */
    public function hasMore(): bool
    {
        return $this->hasMore;
    }
}
