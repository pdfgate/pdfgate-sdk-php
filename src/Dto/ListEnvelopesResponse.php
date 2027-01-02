<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * One page of envelopes returned by the list envelopes endpoint, newest
 * first.
 */
class ListEnvelopesResponse
{
    /** @var list<PdfGateEnvelope> */
    private $envelopes;

    /** @var bool */
    private $hasMore;

    /**
     * @param list<PdfGateEnvelope> $envelopes
     */
    public function __construct(array $envelopes, bool $hasMore)
    {
        $this->envelopes = $envelopes;
        $this->hasMore = $hasMore;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        if (!array_key_exists('envelopes', $payload) || !is_array($payload['envelopes'])) {
            throw new TransportException('Expected "envelopes" to be an array in list envelopes response.');
        }

        $envelopes = array();
        foreach ($payload['envelopes'] as $envelopePayload) {
            if (!is_array($envelopePayload)) {
                throw new TransportException('Expected each envelope response to be an object.');
            }

            $envelopes[] = PdfGateEnvelope::fromArray($envelopePayload);
        }

        if (!array_key_exists('hasMore', $payload)) {
            throw new TransportException('Missing "hasMore" in list envelopes response.');
        }

        return new self($envelopes, (bool) $payload['hasMore']);
    }

    /**
     * The envelopes of the page. The fields of a recipient carry their name
     * and type only. Use getEnvelope() to read their values.
     *
     * @return list<PdfGateEnvelope>
     */
    public function getEnvelopes(): array
    {
        return $this->envelopes;
    }

    /**
     * Whether more envelopes follow the last one of this page. When true,
     * send the ID of the last envelope as startingAfter to get the next
     * page.
     */
    public function hasMore(): bool
    {
        return $this->hasMore;
    }
}
