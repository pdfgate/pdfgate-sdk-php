<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use DateTimeImmutable;
use Exception;
use PdfGate\Enum\EnvelopeStatus;
use PdfGate\Exception\TransportException;

/**
 * Envelope DTO returned by the create envelope endpoint.
 */
class PdfGateEnvelope
{
    /** @var string */
    private $id;

    /** @var string One of the EnvelopeStatus constants. */
    private $status;

    /** @var list<EnvelopeDocumentResponse> */
    private $documents;

    /** @var DateTimeImmutable */
    private $createdAt;

    /** @var DateTimeImmutable|null */
    private $completedAt;

    /** @var DateTimeImmutable|null */
    private $expiredAt;

    /** @var array<string,mixed>|null */
    private $metadata;

    /** @var DateTimeImmutable|null When the envelope will expire if it is not completed. */
    private $expiresAt;

    /** @var DateTimeImmutable|null */
    private $voidedAt;

    /** @var string|null */
    private $voidReason;

    /** @var string|null */
    private $brandingId;

    /** @var string|null */
    private $requestSubject;

    /** @var string|null */
    private $requestNote;

    /** @var list<EnvelopeViewerResponse> */
    private $viewers;

    /** @var EnvelopeTemplateResponse|null */
    private $template;

    /**
     * @param list<EnvelopeDocumentResponse> $documents
     * @param array<string,mixed>|null $metadata
     * @param string $status One of the EnvelopeStatus constants.
     * @param list<EnvelopeViewerResponse> $viewers
     */
    public function __construct(
        string $id,
        string $status,
        array $documents,
        DateTimeImmutable $createdAt,
        ?DateTimeImmutable $completedAt = null,
        ?DateTimeImmutable $expiredAt = null,
        ?array $metadata = null,
        ?DateTimeImmutable $expiresAt = null,
        ?DateTimeImmutable $voidedAt = null,
        ?string $voidReason = null,
        ?string $brandingId = null,
        ?string $requestSubject = null,
        ?string $requestNote = null,
        array $viewers = array(),
        ?EnvelopeTemplateResponse $template = null
    ) {
        $this->id = $id;
        $this->status = $status;
        $this->documents = $documents;
        $this->createdAt = $createdAt;
        $this->completedAt = $completedAt;
        $this->expiredAt = $expiredAt;
        $this->metadata = $metadata;
        $this->expiresAt = $expiresAt;
        $this->voidedAt = $voidedAt;
        $this->voidReason = $voidReason;
        $this->brandingId = $brandingId;
        $this->requestSubject = $requestSubject;
        $this->requestNote = $requestNote;
        $this->viewers = $viewers;
        $this->template = $template;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = array('id', 'status', 'documents', 'createdAt');

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new TransportException(sprintf('Missing "%s" in envelope response.', $field));
            }
        }

        if (!is_array($payload['documents'])) {
            throw new TransportException('Expected "documents" to be an array in envelope response.');
        }

        $documents = array();
        foreach ($payload['documents'] as $documentPayload) {
            if (!is_array($documentPayload)) {
                throw new TransportException('Expected each envelope document response to be an object.');
            }

            $documents[] = EnvelopeDocumentResponse::fromArray($documentPayload);
        }

        if (array_key_exists('metadata', $payload) && $payload['metadata'] !== null && !is_array($payload['metadata'])) {
            throw new TransportException('Expected "metadata" to be an object in envelope response.');
        }

        $viewers = array();
        if (array_key_exists('viewers', $payload) && $payload['viewers'] !== null) {
            if (!is_array($payload['viewers'])) {
                throw new TransportException('Expected "viewers" to be an array in envelope response.');
            }

            foreach ($payload['viewers'] as $viewerPayload) {
                if (!is_array($viewerPayload)) {
                    throw new TransportException('Expected each envelope viewer response to be an object.');
                }

                $viewers[] = EnvelopeViewerResponse::fromArray($viewerPayload);
            }
        }

        $template = null;
        if (array_key_exists('template', $payload) && $payload['template'] !== null) {
            if (!is_array($payload['template'])) {
                throw new TransportException('Expected "template" to be an object in envelope response.');
            }

            $template = EnvelopeTemplateResponse::fromArray($payload['template']);
        }

        return new self(
            (string) $payload['id'],
            (string) $payload['status'],
            $documents,
            self::parseRequiredDate($payload, 'createdAt'),
            self::parseOptionalDate($payload, 'completedAt'),
            self::parseOptionalDate($payload, 'expiredAt'),
            array_key_exists('metadata', $payload) ? $payload['metadata'] : null,
            self::parseOptionalDate($payload, 'expiresAt'),
            self::parseOptionalDate($payload, 'voidedAt'),
            array_key_exists('voidReason', $payload) && $payload['voidReason'] !== null
                ? (string) $payload['voidReason']
                : null,
            array_key_exists('brandingId', $payload) && $payload['brandingId'] !== null
                ? (string) $payload['brandingId']
                : null,
            array_key_exists('requestSubject', $payload) && $payload['requestSubject'] !== null
                ? (string) $payload['requestSubject']
                : null,
            array_key_exists('requestNote', $payload) && $payload['requestNote'] !== null
                ? (string) $payload['requestNote']
                : null,
            $viewers,
            $template
        );
    }

    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns one of the EnvelopeStatus constants.
     */
    public function getStatus(): string
    {
        return $this->status;
    }

    /**
     * @return list<EnvelopeDocumentResponse>
     */
    public function getDocuments(): array
    {
        return $this->documents;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCompletedAt(): ?DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getExpiredAt(): ?DateTimeImmutable
    {
        return $this->expiredAt;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    /**
     * When the envelope will expire if it is not completed.
     */
    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getVoidedAt(): ?DateTimeImmutable
    {
        return $this->voidedAt;
    }

    public function getVoidReason(): ?string
    {
        return $this->voidReason;
    }

    /**
     * ID of the branding the envelope uses, or null when it has no branding.
     */
    public function getBrandingId(): ?string
    {
        return $this->brandingId;
    }

    /**
     * Subject of the signature request email set on the envelope.
     */
    public function getRequestSubject(): ?string
    {
        return $this->requestSubject;
    }

    /**
     * Message of the signature request email set on the envelope.
     */
    public function getRequestNote(): ?string
    {
        return $this->requestNote;
    }

    /**
     * People who do not sign and get a link to the signed documents. Empty
     * when the envelope has no viewers.
     *
     * @return list<EnvelopeViewerResponse>
     */
    public function getViewers(): array
    {
        return $this->viewers;
    }

    /**
     * The signing template the envelope was created from, with the ID of the
     * template and the version it had when the envelope was created. Null
     * when the envelope was not created from a signing template.
     */
    public function getTemplate(): ?EnvelopeTemplateResponse
    {
        return $this->template;
    }

    /**
     * @param array<string,mixed> $payload
     */
    private static function parseRequiredDate(array $payload, string $field): DateTimeImmutable
    {
        try {
            return new DateTimeImmutable((string) $payload[$field]);
        } catch (Exception $e) {
            throw TransportException::causedBy(
                $e,
                sprintf('Invalid "%s" timestamp in envelope response.', $field)
            );
        }
    }

    /**
     * @param array<string,mixed> $payload
     */
    private static function parseOptionalDate(array $payload, string $field): ?DateTimeImmutable
    {
        if (!array_key_exists($field, $payload) || $payload[$field] === null) {
            return null;
        }

        try {
            return new DateTimeImmutable((string) $payload[$field]);
        } catch (Exception $e) {
            throw TransportException::causedBy(
                $e,
                sprintf('Invalid "%s" timestamp in envelope response.', $field)
            );
        }
    }
}
