<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * Viewer payload returned for an envelope.
 *
 * A viewer does not sign. They get an email when a document of the envelope
 * is completed, with a link to the signed documents and their audit logs.
 */
class EnvelopeViewerResponse
{
    /** @var string */
    private $email;

    /** @var string */
    private $name;

    /** @var string|null */
    private $previewLink;

    public function __construct(string $email, string $name, ?string $previewLink = null)
    {
        $this->email = $email;
        $this->name = $name;
        $this->previewLink = $previewLink;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = array('email', 'name');

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new TransportException(sprintf('Missing "%s" in envelope viewer response.', $field));
            }
        }

        return new self(
            (string) $payload['email'],
            (string) $payload['name'],
            array_key_exists('previewLink', $payload) && $payload['previewLink'] !== null
                ? (string) $payload['previewLink']
                : null
        );
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Link to the signed documents and their audit logs. Null until a
     * document of the envelope is completed.
     */
    public function getPreviewLink(): ?string
    {
        return $this->previewLink;
    }
}
