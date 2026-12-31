<?php

declare(strict_types=1);

namespace PdfGate\Dto;

use PdfGate\Exception\TransportException;

/**
 * Pagination payload returned with a page of signing templates.
 */
class SigningTemplatePagination
{
    /** @var int */
    private $page;

    /** @var int */
    private $limit;

    /** @var int */
    private $totalRecords;

    /** @var int */
    private $totalPages;

    public function __construct(int $page, int $limit, int $totalRecords, int $totalPages)
    {
        $this->page = $page;
        $this->limit = $limit;
        $this->totalRecords = $totalRecords;
        $this->totalPages = $totalPages;
    }

    /**
     * @param array<string,mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = array('page', 'limit', 'totalRecords', 'totalPages');

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new TransportException(sprintf('Missing "%s" in signing template pagination response.', $field));
            }
        }

        return new self(
            (int) $payload['page'],
            (int) $payload['limit'],
            (int) $payload['totalRecords'],
            (int) $payload['totalPages']
        );
    }

    /**
     * The returned page, starting from 1.
     */
    public function getPage(): int
    {
        return $this->page;
    }

    /**
     * Signing templates per page.
     */
    public function getLimit(): int
    {
        return $this->limit;
    }

    /**
     * Number of signing templates of the account.
     */
    public function getTotalRecords(): int
    {
        return $this->totalRecords;
    }

    public function getTotalPages(): int
    {
        return $this->totalPages;
    }
}
