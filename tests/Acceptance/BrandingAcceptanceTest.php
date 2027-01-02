<?php

declare(strict_types=1);

namespace PdfGate\Tests\Acceptance;

use DateTimeImmutable;
use PdfGate\Dto\PdfGateBranding;
use PdfGate\Dto\PdfGateEnvelope;
use PdfGate\Exception\ApiException;
use PdfGate\PdfGateClient;
use PHPUnit\Framework\TestCase;

/**
 * Branding, the email subject and message, and the viewers of an envelope.
 *
 * The branding is never marked as the default, so the account's own default
 * stays as it is. The envelopes are never sent, so no emails are delivered.
 */
final class BrandingAcceptanceTest extends TestCase
{
    private const ENVELOPE_SOURCE_HTML = <<<'HTML'
<html>
<body style="font-family: Arial, sans-serif; padding: 40px;">
  <h2>Agreement</h2>
  <div style="margin-top: 30px;">
    <label>Signature</label><br />
    <pdfgate-signature-field name="signature" style="width: 200px; height: 200px;"></pdfgate-signature-field>
  </div>
</body>
</html>
HTML;

    /** @var PdfGateClient */
    private static $client;

    /** @var string */
    private static $envelopeSourceDocumentId;

    /** @var PdfGateBranding|null */
    private static $branding;

    /** @var list<PdfGateEnvelope> */
    private static $envelopes = array();

    public static function setUpBeforeClass(): void
    {
        $apiKey = getenv('PDFGATE_API_KEY');

        if (!$apiKey) {
            self::markTestSkipped('Set PDFGATE_API_KEY to run acceptance tests.');
        }

        self::$client = new PdfGateClient($apiKey);
        $envelopeSource = self::$client->generatePdf(array(
            'html' => self::ENVELOPE_SOURCE_HTML,
            'enableFormFields' => true,
            'metadata' => array('suite' => 'acceptance-branding-envelope-source'),
        ));
        self::$envelopeSourceDocumentId = $envelopeSource->getId();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$client === null) {
            return;
        }

        foreach (self::$envelopes as $envelope) {
            // Every step is tried, so one failed call leaves nothing else behind.
            try {
                self::$client->voidEnvelope($envelope->getId(), 'Acceptance test cleanup');
            } catch (ApiException $exception) {
                // The delete below still removes the envelope.
            }

            try {
                self::$client->deleteEnvelope($envelope->getId());
            } catch (ApiException $exception) {
                // Cleanup is best effort.
            }
        }

        if (self::$branding !== null) {
            try {
                self::$client->deleteBranding(self::$branding->getId());
            } catch (ApiException $exception) {
                // Already deleted by the last test.
            }
        }
    }

    public function testCreateBrandingUploadsTheLogoAndReturnsTheBranding(): void
    {
        self::$branding = self::$client->createBranding(array(
            'name' => 'PHP SDK Acceptance',
            'logo' => self::logo('branding-logo-240x60.png'),
            'primaryColor' => '#0055d4',
            'metadata' => array('source' => 'php-sdk-acceptance'),
        ));

        self::assertNotSame('', self::$branding->getId());
        self::assertSame('PHP SDK Acceptance', self::$branding->getName());
        self::assertFalse(self::$branding->isDefault());
        self::assertSame(240, self::$branding->getLogoWidth());
        self::assertSame(60, self::$branding->getLogoHeight());
        self::assertSame('#0055d4', self::$branding->getPrimaryColor());
        self::assertSame(array('source' => 'php-sdk-acceptance'), self::$branding->getMetadata());
        self::assertMatchesRegularExpression('#/branding/logo/.+\.png$#', self::$branding->getLogoUrl());
        self::assertInstanceOf(DateTimeImmutable::class, self::$branding->getCreatedAt());
    }

    /**
     * @depends testCreateBrandingUploadsTheLogoAndReturnsTheBranding
     */
    public function testCreateBrandingRejectsAColourThatIsTooLightForWhiteText(): void
    {
        try {
            $created = self::$client->createBranding(array(
                'name' => 'PHP SDK Acceptance Light',
                'logo' => self::logo('branding-logo-240x60.png'),
                'primaryColor' => '#ffffff',
            ));
            self::$client->deleteBranding($created->getId());
            self::fail('Expected a colour that is too light for white text to throw.');
        } catch (ApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
        }
    }

    /**
     * @depends testCreateBrandingUploadsTheLogoAndReturnsTheBranding
     */
    public function testGetBrandingAndListBrandingsReturnTheBranding(): void
    {
        $branding = self::branding();

        $fetched = self::$client->getBranding($branding->getId());
        self::assertSame($branding->getId(), $fetched->getId());
        self::assertSame($branding->getLogoUrl(), $fetched->getLogoUrl());

        $list = self::$client->listBrandings(array('name' => $branding->getName(), 'limit' => 100));
        $ids = array();
        foreach ($list->getBrandings() as $item) {
            $ids[] = $item->getId();
        }
        self::assertContains($branding->getId(), $ids);

        $notDefault = self::$client->listBrandings(array(
            'name' => $branding->getName(),
            'isDefault' => false,
            'limit' => 100,
        ));
        $ids = array();
        foreach ($notDefault->getBrandings() as $item) {
            self::assertFalse($item->isDefault());
            $ids[] = $item->getId();
        }
        self::assertContains($branding->getId(), $ids);

        $newest = self::$client->listBrandings(array('limit' => 1));
        self::assertCount(1, $newest->getBrandings());
    }

    /**
     * @depends testGetBrandingAndListBrandingsReturnTheBranding
     */
    public function testUpdateBrandingChangesTheNameAndRemovesTheColourWithNull(): void
    {
        $updated = self::$client->updateBranding(self::branding()->getId(), array(
            'name' => 'PHP SDK Acceptance Renamed',
            'primaryColor' => null,
        ));

        self::assertSame('PHP SDK Acceptance Renamed', $updated->getName());
        self::assertNull($updated->getPrimaryColor());
        self::assertSame(array('source' => 'php-sdk-acceptance'), $updated->getMetadata());
        self::assertSame(240, $updated->getLogoWidth());
    }

    /**
     * @depends testUpdateBrandingChangesTheNameAndRemovesTheColourWithNull
     */
    public function testUpdateBrandingReplacesTheLogoAndKeepsItsAddress(): void
    {
        $branding = self::branding();

        $updated = self::$client->updateBranding($branding->getId(), array(
            'logo' => self::logo('branding-logo-120x120.png'),
            'primaryColor' => '#1a1a1a',
        ));

        self::assertSame(120, $updated->getLogoWidth());
        self::assertSame(120, $updated->getLogoHeight());
        self::assertSame($branding->getLogoUrl(), $updated->getLogoUrl());
        self::assertSame('#1a1a1a', $updated->getPrimaryColor());
        self::assertSame('PHP SDK Acceptance Renamed', $updated->getName());
    }

    /**
     * @depends testUpdateBrandingReplacesTheLogoAndKeepsItsAddress
     */
    public function testUpdateBrandingClearsTheMetadataWithAnEmptyArray(): void
    {
        $updated = self::$client->updateBranding(self::branding()->getId(), array(
            'metadata' => array(),
        ));

        self::assertSame(array(), $updated->getMetadata() ?? array());
        self::assertSame('PHP SDK Acceptance Renamed', $updated->getName());
    }

    /**
     * @depends testUpdateBrandingReplacesTheLogoAndKeepsItsAddress
     */
    public function testCreateEnvelopeTakesTheBrandingTheEmailSubjectAndNoteAndTheViewers(): void
    {
        $branding = self::branding();
        $stamp = bin2hex(random_bytes(8));
        $viewerEmail = 'php-sdk-viewer-' . $stamp . '@example.com';

        $envelope = self::$client->createEnvelope(array(
            'requesterName' => 'Acceptance Suite',
            'brandingId' => $branding->getId(),
            'requestSubject' => 'Please sign {{documentName}}',
            'requestNote' => "Hi {{recipientName}},\n{{requesterName}} asks you to sign.",
            'viewers' => array(
                array('email' => $viewerEmail, 'name' => 'PHP SDK Viewer'),
            ),
            'documents' => array(
                array(
                    'sourceDocumentId' => self::$envelopeSourceDocumentId,
                    'name' => 'Branding Agreement',
                    'recipients' => array(
                        array(
                            'email' => 'php-sdk-branding-' . $stamp . '@example.com',
                            'name' => 'PHP SDK Branding Acceptance',
                            'requestSubject' => 'For you only',
                            'requestNote' => 'This message is for one recipient.',
                        ),
                    ),
                ),
            ),
        ));
        self::$envelopes[] = $envelope;

        self::assertSame($branding->getId(), $envelope->getBrandingId());
        self::assertSame('Please sign {{documentName}}', $envelope->getRequestSubject());
        self::assertSame(
            "Hi {{recipientName}},\n{{requesterName}} asks you to sign.",
            $envelope->getRequestNote()
        );
        $viewers = $envelope->getViewers();
        self::assertCount(1, $viewers);
        self::assertSame($viewerEmail, $viewers[0]->getEmail());
        self::assertSame('PHP SDK Viewer', $viewers[0]->getName());
        self::assertNull($viewers[0]->getPreviewLink());

        $recipient = $envelope->getDocuments()[0]->getRecipients()[0];
        self::assertSame('For you only', $recipient->getRequestSubject());
        self::assertSame('This message is for one recipient.', $recipient->getRequestNote());

        $fetched = self::$client->getEnvelope($envelope->getId());
        self::assertSame($branding->getId(), $fetched->getBrandingId());
        self::assertCount(1, $fetched->getViewers());
    }

    public function testCreateEnvelopeWithBrandingIdNullCreatesAnEnvelopeWithoutABranding(): void
    {
        $envelope = self::$client->createEnvelope(array(
            'requesterName' => 'Acceptance Suite',
            'brandingId' => null,
            'documents' => array(
                array(
                    'sourceDocumentId' => self::$envelopeSourceDocumentId,
                    'name' => 'No Branding Agreement',
                    'recipients' => array(
                        array(
                            'email' => 'php-sdk-nobrand-' . bin2hex(random_bytes(8)) . '@example.com',
                            'name' => 'PHP SDK No Branding',
                        ),
                    ),
                ),
            ),
        ));
        self::$envelopes[] = $envelope;

        self::assertNull($envelope->getBrandingId());
        self::assertSame(array(), $envelope->getViewers());
        self::assertNull($envelope->getRequestSubject());
    }

    public function testCreateEnvelopeRejectsAnUnknownPlaceholderAndAViewerWhoIsAlsoARecipient(): void
    {
        $email = 'php-sdk-refused-' . bin2hex(random_bytes(8)) . '@example.com';
        $documents = array(
            array(
                'sourceDocumentId' => self::$envelopeSourceDocumentId,
                'name' => 'Refused Agreement',
                'recipients' => array(
                    array('email' => $email, 'name' => 'PHP SDK Refused'),
                ),
            ),
        );

        try {
            self::$envelopes[] = self::$client->createEnvelope(array(
                'requesterName' => 'Acceptance Suite',
                'requestSubject' => 'Hello {{unknownPlaceholder}}',
                'documents' => $documents,
            ));
            self::fail('Expected an unknown placeholder to throw.');
        } catch (ApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
            self::assertStringContainsString('unknownPlaceholder', $exception->getResponseBody());
        }

        try {
            self::$envelopes[] = self::$client->createEnvelope(array(
                'requesterName' => 'Acceptance Suite',
                'viewers' => array(
                    array('email' => $email, 'name' => 'Also A Recipient'),
                ),
                'documents' => $documents,
            ));
            self::fail('Expected a viewer who is also a recipient to throw.');
        } catch (ApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
        }
    }

    /**
     * @depends testCreateEnvelopeTakesTheBrandingTheEmailSubjectAndNoteAndTheViewers
     */
    public function testDeleteBrandingRemovesTheBranding(): void
    {
        $branding = self::branding();

        self::$client->deleteBranding($branding->getId());

        try {
            self::$client->getBranding($branding->getId());
            self::fail('Expected reading a deleted branding to throw.');
        } catch (ApiException $exception) {
            self::assertSame(404, $exception->getStatusCode());
        }
    }

    private static function branding(): PdfGateBranding
    {
        if (self::$branding === null) {
            self::fail('The branding was not created.');
        }

        return self::$branding;
    }

    private static function logo(string $fileName): \CURLFile
    {
        $path = __DIR__ . '/fixtures/' . $fileName;
        if (!file_exists($path)) {
            self::markTestSkipped('Missing acceptance fixture: tests/Acceptance/fixtures/' . $fileName);
        }

        return new \CURLFile($path, 'image/png', $fileName);
    }
}
