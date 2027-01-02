<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * One choice of a select or radio field of a signing template.
 */
class SigningTemplateFieldOptionResponse
{
    /** @var string */
    private $label;

    /** @var mixed|null */
    private $value;

    /**
     * @param mixed|null $value
     */
    public function __construct(string $label, $value = null)
    {
        $this->label = $label;
        $this->value = $value;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        if (!array_key_exists('label', $payload)) {
            throw new TransportException('Missing "label" in signing template field option response.');
        }

        return new self(
            (string) $payload['label'],
            $payload['value'] ?? null
        );
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * @return mixed|null
     */
    public function getValue()
    {
        return $this->value;
    }
}
