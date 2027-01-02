<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * One page of documents returned by the list documents endpoint, newest
 * first.
 */
class ListDocumentsResponse
{
    /** @var list<PdfGateDocumentMetadata> */
    private $documents;

    /** @var bool */
    private $hasMore;

    /**
     * @param list<PdfGateDocumentMetadata> $documents
     */
    public function __construct(array $documents, bool $hasMore)
    {
        $this->documents = $documents;
        $this->hasMore = $hasMore;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        if (!array_key_exists('documents', $payload) || !is_array($payload['documents'])) {
            throw new TransportException('Expected "documents" to be an array in list documents response.');
        }

        $documents = array();
        foreach ($payload['documents'] as $documentPayload) {
            if (!is_array($documentPayload)) {
                throw new TransportException('Expected each document response to be an object.');
            }

            $documents[] = PdfGateDocumentMetadata::fromArray($documentPayload);
        }

        if (!array_key_exists('hasMore', $payload)) {
            throw new TransportException('Missing "hasMore" in list documents response.');
        }

        return new self($documents, (bool) $payload['hasMore']);
    }

    /**
     * The documents of the page, without a file URL. Use getDocument() to get
     * a link to the file of a document.
     *
     * @return list<PdfGateDocumentMetadata>
     */
    public function getDocuments(): array
    {
        return $this->documents;
    }

    /**
     * Whether more documents follow the last one of this page. When true,
     * send the ID of the last document as startingAfter to get the next
     * page.
     */
    public function hasMore(): bool
    {
        return $this->hasMore;
    }
}
