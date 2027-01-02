<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * Document metadata DTO returned by JSON PDFGate endpoints.
 */
class PdfGateDocumentMetadata
{
    /** @var string */
    private $id;

    /** @var string */
    private $status;

    /** @var string|null */
    private $type;

    /** @var string|null */
    private $fileUrl;

    /** @var int|null */
    private $size;

    /** @var string */
    private $createdAt;

    /** @var string|null */
    private $derivedFrom;

    /** @var array<string,mixed>|null */
    private $metadata;

    /** @var string|null */
    private $expiresAt;

    /**
     * @param array<string,mixed>|null $metadata
     */
    public function __construct(
        string $id,
        string $status,
        ?string $type,
        ?string $fileUrl,
        ?int $size,
        string $createdAt,
        ?string $derivedFrom = null,
        ?array $metadata = null,
        ?string $expiresAt = null
    ) {
        $this->id = $id;
        $this->status = $status;
        $this->type = $type;
        $this->fileUrl = $fileUrl;
        $this->size = $size;
        $this->createdAt = $createdAt;
        $this->derivedFrom = $derivedFrom;
        $this->metadata = $metadata;
        $this->expiresAt = $expiresAt;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = array('id', 'status', 'createdAt');

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new TransportException(sprintf('Missing "%s" in document metadata response.', $field));
            }
        }

        if (array_key_exists('metadata', $payload) && $payload['metadata'] !== null && !is_array($payload['metadata'])) {
            throw new TransportException('Expected "metadata" to be an object in document metadata response.');
        }

        return new self(
            (string) $payload['id'],
            (string) $payload['status'],
            array_key_exists('type', $payload) ? (string) $payload['type'] : null,
            array_key_exists('fileUrl', $payload) ? (string) $payload['fileUrl'] : null,
            array_key_exists('size', $payload) && $payload['size'] !== null ? (int) $payload['size'] : null,
            (string) $payload['createdAt'],
            array_key_exists('derivedFrom', $payload) ? (string) $payload['derivedFrom'] : null,
            array_key_exists('metadata', $payload) ? $payload['metadata'] : null,
            array_key_exists('expiresAt', $payload) && $payload['expiresAt'] !== null
                ? (string) $payload['expiresAt']
                : null
        );
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function getFileUrl(): ?string
    {
        return $this->fileUrl;
    }

    /**
     * Size of the file in bytes. It is `null` for a document that has no file yet.
     */
    public function getSize(): ?int
    {
        return $this->size;
    }

    public function getCreatedAt(): string
    {
        return $this->createdAt;
    }

    public function getDerivedFrom(): ?string
    {
        return $this->derivedFrom;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    /**
     * When the stored file expires, as an ISO 8601 string.
     */
    public function getExpiresAt(): ?string
    {
        return $this->expiresAt;
    }
}
