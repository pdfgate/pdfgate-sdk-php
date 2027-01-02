<?php

declare(strict_types=1);

namespace PdfGate\Enum;

/**
 * Where an envelope was created.
 */
final class EnvelopeSource
{
    public const API = 'api';
    public const DASHBOARD = 'dashboard';

    private function __construct()
    {
    }
}
