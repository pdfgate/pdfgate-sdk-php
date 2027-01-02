<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * One page of brandings returned by the list brandings endpoint, newest
 * first.
 */
class ListBrandingsResponse
{
    /** @var list<PdfGateBranding> */
    private $brandings;

    /** @var bool */
    private $hasMore;

    /**
     * @param list<PdfGateBranding> $brandings
     */
    public function __construct(array $brandings, bool $hasMore)
    {
        $this->brandings = $brandings;
        $this->hasMore = $hasMore;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        if (!array_key_exists('brandings', $payload) || !is_array($payload['brandings'])) {
            throw new TransportException('Expected "brandings" to be an array in list brandings response.');
        }

        $brandings = array();
        foreach ($payload['brandings'] as $brandingPayload) {
            if (!is_array($brandingPayload)) {
                throw new TransportException('Expected each branding response to be an object.');
            }

            $brandings[] = PdfGateBranding::fromArray($brandingPayload);
        }

        if (!array_key_exists('hasMore', $payload)) {
            throw new TransportException('Missing "hasMore" in list brandings response.');
        }

        return new self($brandings, (bool) $payload['hasMore']);
    }

    /**
     * The brandings of the page.
     *
     * @return list<PdfGateBranding>
     */
    public function getBrandings(): array
    {
        return $this->brandings;
    }

    /**
     * Whether more brandings follow the last one of this page. When true,
     * send the ID of the last branding as startingAfter to get the next
     * page.
     */
    public function hasMore(): bool
    {
        return $this->hasMore;
    }
}
