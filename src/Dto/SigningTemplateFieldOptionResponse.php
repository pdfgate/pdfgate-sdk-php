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

    /** @var int|null */
    private $page;

    /** @var string|null */
    private $buttonValue;

    /**
     * @param mixed|null $value
     */
    public function __construct(string $label, $value = null, ?int $page = null, ?string $buttonValue = null)
    {
        $this->label = $label;
        $this->value = $value;
        $this->page = $page;
        $this->buttonValue = $buttonValue;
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
            $payload['value'] ?? null,
            array_key_exists('page', $payload) && $payload['page'] !== null
                ? (int) $payload['page']
                : null,
            array_key_exists('buttonValue', $payload) && $payload['buttonValue'] !== null
                ? (string) $payload['buttonValue']
                : null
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

    /**
     * Page of a radio button, starting from 1.
     */
    public function getPage(): ?int
    {
        return $this->page;
    }

    /**
     * Value of a radio button inside the PDF.
     */
    public function getButtonValue(): ?string
    {
        return $this->buttonValue;
    }
}
