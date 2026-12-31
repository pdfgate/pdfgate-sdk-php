<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * Document payload returned inside a signing template response.
 */
class SigningTemplateDocumentResponse
{
    /** @var string */
    private $documentId;

    /** @var string */
    private $name;

    /** @var list<SigningTemplateRoleResponse> */
    private $roles;

    /**
     * @param list<SigningTemplateRoleResponse> $roles
     */
    public function __construct(string $documentId, string $name, array $roles)
    {
        $this->documentId = $documentId;
        $this->name = $name;
        $this->roles = $roles;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = array('documentId', 'name', 'roles');

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new TransportException(sprintf('Missing "%s" in signing template document response.', $field));
            }
        }

        if (!is_array($payload['roles'])) {
            throw new TransportException('Expected "roles" to be an array in signing template document response.');
        }

        $roles = array();
        foreach ($payload['roles'] as $rolePayload) {
            if (!is_array($rolePayload)) {
                throw new TransportException('Expected each signing template role response to be an object.');
            }

            $roles[] = SigningTemplateRoleResponse::fromArray($rolePayload);
        }

        return new self(
            (string) $payload['documentId'],
            (string) $payload['name'],
            $roles
        );
    }

    /**
     * ID of the document in the signing template. Send it as documentId when
     * an envelope is created from the template.
     */
    public function getDocumentId(): string
    {
        return $this->documentId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * The roles of the document. Every role needs one recipient in an
     * envelope created from the template.
     *
     * @return list<SigningTemplateRoleResponse>
     */
    public function getRoles(): array
    {
        return $this->roles;
    }
}
