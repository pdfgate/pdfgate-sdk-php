<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * Signing template payload returned for an envelope that was created from a
 * signing template.
 */
class EnvelopeTemplateResponse
{
    /** @var string */
    private $id;

    /** @var int */
    private $version;

    public function __construct(string $id, int $version)
    {
        $this->id = $id;
        $this->version = $version;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = array('id', 'version');

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new TransportException(sprintf('Missing "%s" in envelope template response.', $field));
            }
        }

        return new self(
            (string) $payload['id'],
            (int) $payload['version']
        );
    }

    /**
     * ID of the signing template.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Version of the signing template when the envelope was created.
     */
    public function getVersion(): int
    {
        return $this->version;
    }
}
