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

    /** @var SigningTemplatePagination */
    private $pagination;

    /**
     * @param list<PdfGateSigningTemplate> $signingTemplates
     */
    public function __construct(array $signingTemplates, SigningTemplatePagination $pagination)
    {
        $this->signingTemplates = $signingTemplates;
        $this->pagination = $pagination;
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

        if (!array_key_exists('pagination', $payload) || !is_array($payload['pagination'])) {
            throw new TransportException('Expected "pagination" to be an object in list signing templates response.');
        }

        return new self(
            $signingTemplates,
            SigningTemplatePagination::fromArray($payload['pagination'])
        );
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

    public function getPagination(): SigningTemplatePagination
    {
        return $this->pagination;
    }
}
