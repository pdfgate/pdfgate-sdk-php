<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Enum\DocumentFieldType;
use PdfGate\Exception\TransportException;

/**
 * Field payload returned for a role of a signing template document.
 *
 * Everything after the name, the type and required is present only when it is
 * set on the field, and is null otherwise.
 */
class SigningTemplateFieldResponse
{
    /** @var string */
    private $name;

    /** @var string One of the DocumentFieldType constants. */
    private $type;

    /** @var bool Whether the recipient must fill in the field. */
    private $required;

    /** @var int|null */
    private $page;

    /** @var string|null */
    private $description;

    /** @var string|null */
    private $format;

    /** @var int|null */
    private $maxLength;

    /** @var bool|null */
    private $disabled;

    /** @var bool|null */
    private $autoFill;

    /** @var bool|null */
    private $checked;

    /** @var mixed|null */
    private $value;

    /** @var list<SigningTemplateFieldOptionResponse> */
    private $options;

    /**
     * @param string $type One of the DocumentFieldType constants.
     * @param mixed|null $value
     * @param list<SigningTemplateFieldOptionResponse> $options
     */
    public function __construct(
        string $name,
        string $type,
        bool $required,
        ?int $page = null,
        ?string $description = null,
        ?string $format = null,
        ?int $maxLength = null,
        ?bool $disabled = null,
        ?bool $autoFill = null,
        ?bool $checked = null,
        $value = null,
        array $options = array()
    ) {
        $this->name = $name;
        $this->type = $type;
        $this->required = $required;
        $this->page = $page;
        $this->description = $description;
        $this->format = $format;
        $this->maxLength = $maxLength;
        $this->disabled = $disabled;
        $this->autoFill = $autoFill;
        $this->checked = $checked;
        $this->value = $value;
        $this->options = $options;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = array('name', 'type', 'required');

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new TransportException(sprintf('Missing "%s" in signing template field response.', $field));
            }
        }

        $options = array();
        if (array_key_exists('options', $payload) && $payload['options'] !== null) {
            if (!is_array($payload['options'])) {
                throw new TransportException('Expected "options" to be an array in signing template field response.');
            }

            foreach ($payload['options'] as $optionPayload) {
                if (!is_array($optionPayload)) {
                    throw new TransportException('Expected each signing template field option response to be an object.');
                }

                $options[] = SigningTemplateFieldOptionResponse::fromArray($optionPayload);
            }
        }

        return new self(
            (string) $payload['name'],
            (string) $payload['type'],
            (bool) $payload['required'],
            self::optionalInt($payload, 'page'),
            self::optionalString($payload, 'description'),
            self::optionalString($payload, 'format'),
            self::optionalInt($payload, 'maxLength'),
            self::optionalBool($payload, 'disabled'),
            self::optionalBool($payload, 'autoFill'),
            self::optionalBool($payload, 'checked'),
            $payload['value'] ?? null,
            $options
        );
    }

    /**
     * @param array<string,mixed> $payload
     */
    private static function optionalString(array $payload, string $key): ?string
    {
        if (!array_key_exists($key, $payload) || $payload[$key] === null) {
            return null;
        }

        return (string) $payload[$key];
    }

    /**
     * @param array<string,mixed> $payload
     */
    private static function optionalInt(array $payload, string $key): ?int
    {
        if (!array_key_exists($key, $payload) || $payload[$key] === null) {
            return null;
        }

        return (int) $payload[$key];
    }

    /**
     * @param array<string,mixed> $payload
     */
    private static function optionalBool(array $payload, string $key): ?bool
    {
        if (!array_key_exists($key, $payload) || $payload[$key] === null) {
            return null;
        }

        return (bool) $payload[$key];
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns one of the DocumentFieldType constants.
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Whether the recipient must fill in the field.
     */
    public function isRequired(): bool
    {
        return $this->required;
    }

    /**
     * Page of the document the field is on, starting from 1.
     */
    public function getPage(): ?int
    {
        return $this->page;
    }

    /**
     * Help text shown to the recipient for the field.
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Date and time format of a date, time or datetime field.
     */
    public function getFormat(): ?string
    {
        return $this->format;
    }

    /**
     * Maximum number of characters of a text field.
     */
    public function getMaxLength(): ?int
    {
        return $this->maxLength;
    }

    /**
     * Whether the field is read-only for the recipient.
     */
    public function isDisabled(): ?bool
    {
        return $this->disabled;
    }

    /**
     * Whether a datetime field is filled in with the date and time of signing.
     */
    public function isAutoFill(): ?bool
    {
        return $this->autoFill;
    }

    /**
     * Whether a checkbox starts ticked.
     */
    public function isChecked(): ?bool
    {
        return $this->checked;
    }

    /**
     * The value the field starts with.
     *
     * @return mixed|null
     */
    public function getValue()
    {
        return $this->value;
    }

    /**
     * The choices of a select or radio field. Empty when the field has no
     * options.
     *
     * @return list<SigningTemplateFieldOptionResponse>
     */
    public function getOptions(): array
    {
        return $this->options;
    }
}
