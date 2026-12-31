<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * Role payload returned for a signing template document, with the fields its
 * recipient fills in.
 */
class SigningTemplateRoleResponse
{
    /** @var string */
    private $name;

    /** @var list<SigningTemplateFieldResponse> */
    private $fields;

    /**
     * @param list<SigningTemplateFieldResponse> $fields
     */
    public function __construct(string $name, array $fields)
    {
        $this->name = $name;
        $this->fields = $fields;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = array('name', 'fields');

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new TransportException(sprintf('Missing "%s" in signing template role response.', $field));
            }
        }

        if (!is_array($payload['fields'])) {
            throw new TransportException('Expected "fields" to be an array in signing template role response.');
        }

        $fields = array();
        foreach ($payload['fields'] as $fieldPayload) {
            if (!is_array($fieldPayload)) {
                throw new TransportException('Expected each signing template field response to be an object.');
            }

            $fields[] = SigningTemplateFieldResponse::fromArray($fieldPayload);
        }

        return new self(
            (string) $payload['name'],
            $fields
        );
    }

    /**
     * Name of the role. Send it as the role of the recipient who takes this
     * place.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * The fields the recipient of this role fills in.
     *
     * @return list<SigningTemplateFieldResponse>
     */
    public function getFields(): array
    {
        return $this->fields;
    }
}
