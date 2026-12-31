<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use DateTimeImmutable;
use Exception;
use PdfGate\Exception\TransportException;

/**
 * Signing template DTO returned by the signing template endpoints.
 *
 * A signing template holds one or more documents with their fillable fields
 * and roles, and is sent for signing more than once. Each envelope created
 * from it gets its own copy of the documents.
 */
class PdfGateSigningTemplate
{
    /** @var string */
    private $id;

    /** @var string */
    private $name;

    /** @var int|null */
    private $version;

    /** @var list<SigningTemplateDocumentResponse> */
    private $documents;

    /** @var array<string,mixed>|null */
    private $metadata;

    /** @var DateTimeImmutable */
    private $createdAt;

    /** @var DateTimeImmutable|null */
    private $updatedAt;

    /**
     * @param list<SigningTemplateDocumentResponse> $documents
     * @param array<string,mixed>|null $metadata
     */
    public function __construct(
        string $id,
        string $name,
        array $documents,
        DateTimeImmutable $createdAt,
        ?int $version = null,
        ?array $metadata = null,
        ?DateTimeImmutable $updatedAt = null
    ) {
        $this->id = $id;
        $this->name = $name;
        $this->documents = $documents;
        $this->createdAt = $createdAt;
        $this->version = $version;
        $this->metadata = $metadata;
        $this->updatedAt = $updatedAt;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = array('id', 'name', 'documents', 'createdAt');

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new TransportException(sprintf('Missing "%s" in signing template response.', $field));
            }
        }

        if (!is_array($payload['documents'])) {
            throw new TransportException('Expected "documents" to be an array in signing template response.');
        }

        $documents = array();
        foreach ($payload['documents'] as $documentPayload) {
            if (!is_array($documentPayload)) {
                throw new TransportException('Expected each signing template document response to be an object.');
            }

            $documents[] = SigningTemplateDocumentResponse::fromArray($documentPayload);
        }

        if (array_key_exists('metadata', $payload) && $payload['metadata'] !== null && !is_array($payload['metadata'])) {
            throw new TransportException('Expected "metadata" to be an object in signing template response.');
        }

        return new self(
            (string) $payload['id'],
            (string) $payload['name'],
            $documents,
            self::parseDate($payload, 'createdAt'),
            array_key_exists('version', $payload) && $payload['version'] !== null
                ? (int) $payload['version']
                : null,
            array_key_exists('metadata', $payload) ? $payload['metadata'] : null,
            array_key_exists('updatedAt', $payload) && $payload['updatedAt'] !== null
                ? self::parseDate($payload, 'updatedAt')
                : null
        );
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Version of the template that the latest envelope was created from.
     * Null until the first envelope is created from the template.
     */
    public function getVersion(): ?int
    {
        return $this->version;
    }

    /**
     * @return list<SigningTemplateDocumentResponse>
     */
    public function getDocuments(): array
    {
        return $this->documents;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param array<string,mixed> $payload
     */
    private static function parseDate(array $payload, string $field): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable((string) $payload[$field]);
        } catch (Exception $e) {
            throw TransportException::causedBy(
                $e,
                sprintf('Invalid "%s" timestamp in signing template response.', $field)
            );
        }
    }
}
