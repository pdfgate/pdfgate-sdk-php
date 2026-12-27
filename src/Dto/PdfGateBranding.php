<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use DateTimeImmutable;
use Exception;
use PdfGate\Exception\TransportException;

/**
 * Branding DTO returned by the branding endpoints.
 *
 * A branding is a logo and an optional colour, shown in the signing emails,
 * on the signing page and in the audit log of the envelopes that use it.
 */
class PdfGateBranding
{
    /** @var string */
    private $id;

    /** @var string */
    private $name;

    /** @var bool Whether envelopes created without a brandingId use this branding. */
    private $isDefault;

    /** @var string */
    private $logoUrl;

    /** @var int Logo width in pixels. */
    private $logoWidth;

    /** @var int Logo height in pixels. */
    private $logoHeight;

    /** @var string|null */
    private $primaryColor;

    /** @var array<string,mixed>|null */
    private $metadata;

    /** @var DateTimeImmutable */
    private $createdAt;

    /** @var DateTimeImmutable|null */
    private $updatedAt;

    /**
     * @param array<string,mixed>|null $metadata
     */
    public function __construct(
        string $id,
        string $name,
        bool $isDefault,
        string $logoUrl,
        int $logoWidth,
        int $logoHeight,
        DateTimeImmutable $createdAt,
        ?string $primaryColor = null,
        ?array $metadata = null,
        ?DateTimeImmutable $updatedAt = null
    ) {
        $this->id = $id;
        $this->name = $name;
        $this->isDefault = $isDefault;
        $this->logoUrl = $logoUrl;
        $this->logoWidth = $logoWidth;
        $this->logoHeight = $logoHeight;
        $this->createdAt = $createdAt;
        $this->primaryColor = $primaryColor;
        $this->metadata = $metadata;
        $this->updatedAt = $updatedAt;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = array('id', 'name', 'isDefault', 'logoUrl', 'logoWidth', 'logoHeight', 'createdAt');

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new TransportException(sprintf('Missing "%s" in branding response.', $field));
            }
        }

        if (array_key_exists('metadata', $payload) && $payload['metadata'] !== null && !is_array($payload['metadata'])) {
            throw new TransportException('Expected "metadata" to be an object in branding response.');
        }

        return new self(
            (string) $payload['id'],
            (string) $payload['name'],
            (bool) $payload['isDefault'],
            (string) $payload['logoUrl'],
            (int) $payload['logoWidth'],
            (int) $payload['logoHeight'],
            self::parseDate($payload, 'createdAt'),
            array_key_exists('primaryColor', $payload) && $payload['primaryColor'] !== null
                ? (string) $payload['primaryColor']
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
     * Whether envelopes created without a brandingId use this branding.
     */
    public function isDefault(): bool
    {
        return $this->isDefault;
    }

    /**
     * Address of the logo image. The address of a replaced logo keeps
     * working. Its ending follows the file type, so it changes when a PNG is
     * replaced with a JPG. The new image can take up to 10 minutes to appear.
     */
    public function getLogoUrl(): string
    {
        return $this->logoUrl;
    }

    /**
     * Logo width in pixels.
     */
    public function getLogoWidth(): int
    {
        return $this->logoWidth;
    }

    /**
     * Logo height in pixels.
     */
    public function getLogoHeight(): int
    {
        return $this->logoHeight;
    }

    /**
     * Hex colour such as #0055d4, or null when the branding has no colour.
     */
    public function getPrimaryColor(): ?string
    {
        return $this->primaryColor;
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
                sprintf('Invalid "%s" timestamp in branding response.', $field)
            );
        }
    }
}
