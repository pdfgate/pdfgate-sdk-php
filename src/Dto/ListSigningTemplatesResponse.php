<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * One page of signing templates returned by the list signing templates
 * endpoint, newest first.
 */
class ListSigningTemplatesResponse
{
    /** @var list<PdfGateSigningTemplate> */
    private $signingTemplates;

    /** @var bool */
    private $hasMore;

    /**
     * @param list<PdfGateSigningTemplate> $signingTemplates
     */
    public function __construct(array $signingTemplates, bool $hasMore)
    {
        $this->signingTemplates = $signingTemplates;
        $this->hasMore = $hasMore;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        if (!array_key_exists('signingTemplates', $payload) || !is_array($payload['signingTemplates'])) {
            throw new TransportException('Expected "signingTemplates" to be an array in list signing templates response.');
        }

        $signingTemplates = array();
        foreach ($payload['signingTemplates'] as $signingTemplatePayload) {
            if (!is_array($signingTemplatePayload)) {
                throw new TransportException('Expected each signing template response to be an object.');
            }

            $signingTemplates[] = PdfGateSigningTemplate::fromArray($signingTemplatePayload);
        }

        if (!array_key_exists('hasMore', $payload)) {
            throw new TransportException('Missing "hasMore" in list signing templates response.');
        }

        return new self($signingTemplates, (bool) $payload['hasMore']);
    }

    /**
     * The signing templates of the page.
     *
     * @return list<PdfGateSigningTemplate>
     */
    public function getSigningTemplates(): array
    {
        return $this->signingTemplates;
    }

    /**
     * Whether more signing templates follow the last one of this page. When
     * true, send the ID of the last signing template as startingAfter to get
     * the next page.
     */
    public function hasMore(): bool
    {
        return $this->hasMore;
    }
}
