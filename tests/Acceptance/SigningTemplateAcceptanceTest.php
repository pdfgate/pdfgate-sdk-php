<?php

declare(strict_types=1);

namespace PdfGate\Tests\Acceptance;

use DateTimeImmutable;
use PdfGate\Dto\PdfGateDocumentMetadata;
use PdfGate\Dto\PdfGateEnvelope;
use PdfGate\Dto\PdfGateSigningTemplate;
use PdfGate\Enum\DocumentFieldType;
use PdfGate\Enum\EnvelopeStatus;
use PdfGate\Exception\ApiException;
use PdfGate\PdfGateClient;
use PHPUnit\Framework\TestCase;

/**
 * Signing templates and the envelope created from one.
 *
 * The envelope is never sent and its recipients are embedded, so no emails
 * are delivered.
 */
final class SigningTemplateAcceptanceTest extends TestCase
{
    private const SOURCE_HTML = <<<'HTML'
<html>
<body style="font-family: Arial, sans-serif; padding: 40px;">
  <h2>%s</h2>
  <div style="margin-top: 30px;">
    <label>Full name</label><br />
    <input type="text" name="employee_name" pdfgate-role="employee" style="width: 300px; height: 30px;" />
  </div>
  <div style="margin-top: 30px;">
    <label>Employee signature</label><br />
    <pdfgate-signature-field name="employee_signature" pdfgate-role="employee" style="width: 200px; height: 60px;"></pdfgate-signature-field>
  </div>
  <div style="margin-top: 30px;">
    <label>Manager signature</label><br />
    <pdfgate-signature-field name="manager_signature" pdfgate-role="manager" style="width: 200px; height: 60px;"></pdfgate-signature-field>
  </div>
</body>
</html>
HTML;

    /** @var PdfGateClient */
    private static $client;

    /** @var PdfGateDocumentMetadata|null */
    private static $sourceDocument;

    /** @var PdfGateDocumentMetadata|null */
    private static $secondSourceDocument;

    /** @var PdfGateSigningTemplate|null */
    private static $template;

    /** @var PdfGateEnvelope|null */
    private static $envelope;

    public static function setUpBeforeClass(): void
    {
        $apiKey = getenv('PDFGATE_API_KEY');

        if (!$apiKey) {
            self::markTestSkipped('Set PDFGATE_API_KEY to run acceptance tests.');
        }

        self::$client = new PdfGateClient($apiKey);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$client === null) {
            return;
        }

        // Every step is tried, so one failed call leaves nothing else behind.
        if (self::$envelope !== null) {
            $envelopeId = self::$envelope->getId();
            self::cleanUp('void envelope ' . $envelopeId, static function () use ($envelopeId): void {
                self::$client->voidEnvelope($envelopeId, 'Acceptance test cleanup');
            });
            self::cleanUp('delete envelope ' . $envelopeId, static function () use ($envelopeId): void {
                self::$client->deleteEnvelope($envelopeId);
            });

            foreach (self::$envelope->getDocuments() as $document) {
                foreach ($document->getRecipients() as $recipient) {
                    $recipientId = $recipient->getRecipientId();
                    if ($recipientId === null) {
                        continue;
                    }

                    self::cleanUp('delete recipient ' . $recipientId, static function () use ($recipientId): void {
                        self::$client->deleteRecipient($recipientId);
                    });
                }
            }
        }

        if (self::$template !== null) {
            $templateId = self::$template->getId();
            self::cleanUp('delete signing template ' . $templateId, static function () use ($templateId): void {
                self::$client->deleteSigningTemplate($templateId);
            });
        }

        foreach (array(self::$sourceDocument, self::$secondSourceDocument) as $document) {
            if ($document === null) {
                continue;
            }

            $documentId = $document->getId();
            self::cleanUp('delete document ' . $documentId, static function () use ($documentId): void {
                self::$client->deleteDocument($documentId);
            });
        }
    }

    public function testCreateSigningTemplateCopiesTheDocumentAndReturnsItsRolesAndFields(): void
    {
        self::$sourceDocument = self::$client->generatePdf(array(
            'html' => sprintf(self::SOURCE_HTML, 'Employment contract'),
            'enableFormFields' => true,
            'metadata' => array('suite' => 'acceptance-signing-template-source'),
        ));

        self::$template = self::$client->createSigningTemplate(array(
            'name' => 'PHP SDK Acceptance',
            'documents' => array(
                array('sourceDocumentId' => self::$sourceDocument->getId(), 'name' => 'Contract'),
            ),
            'metadata' => array('source' => 'php-sdk-acceptance'),
        ));

        self::assertNotSame('', self::$template->getId());
        self::assertSame('PHP SDK Acceptance', self::$template->getName());
        self::assertNull(self::$template->getVersion());
        self::assertNull(self::$template->getUpdatedAt());
        self::assertSame(array('source' => 'php-sdk-acceptance'), self::$template->getMetadata());
        self::assertInstanceOf(DateTimeImmutable::class, self::$template->getCreatedAt());

        $documents = self::$template->getDocuments();
        self::assertCount(1, $documents);
        self::assertSame('Contract', $documents[0]->getName());
        self::assertNotSame(self::$sourceDocument->getId(), $documents[0]->getDocumentId());

        $roles = $documents[0]->getRoles();
        $roleNames = array();
        foreach ($roles as $role) {
            $roleNames[] = $role->getName();
        }
        self::assertSame(array('employee', 'manager'), $roleNames);

        $employeeFields = $roles[0]->getFields();
        $fieldSummaries = array();
        foreach ($employeeFields as $field) {
            $fieldSummaries[] = $field->getName() . ':' . $field->getType();
        }
        self::assertSame(
            array(
                'employee_name:' . DocumentFieldType::TEXT,
                'employee_signature:' . DocumentFieldType::SIGNATURE,
            ),
            $fieldSummaries
        );
        self::assertTrue($employeeFields[0]->isRequired());
        self::assertSame(1, $employeeFields[0]->getPage());
    }

    /**
     * @depends testCreateSigningTemplateCopiesTheDocumentAndReturnsItsRolesAndFields
     */
    public function testCreateSigningTemplateRejectsASourceDocumentThatDoesNotExist(): void
    {
        try {
            $created = self::$client->createSigningTemplate(array(
                'name' => 'PHP SDK Acceptance Missing',
                'documents' => array(
                    array('sourceDocumentId' => '000000000000000000000000', 'name' => 'Contract'),
                ),
            ));
            self::$client->deleteSigningTemplate($created->getId());
            self::fail('Expected a source document that does not exist to throw.');
        } catch (ApiException $exception) {
            self::assertSame(404, $exception->getStatusCode());
        }
    }

    /**
     * @depends testCreateSigningTemplateCopiesTheDocumentAndReturnsItsRolesAndFields
     */
    public function testGetSigningTemplateAndListSigningTemplatesReturnTheSigningTemplate(): void
    {
        $template = self::template();

        $fetched = self::$client->getSigningTemplate($template->getId());
        self::assertSame($template->getId(), $fetched->getId());
        self::assertSame(
            $template->getDocuments()[0]->getDocumentId(),
            $fetched->getDocuments()[0]->getDocumentId()
        );

        $documentId = $template->getDocuments()[0]->getDocumentId();

        $list = self::$client->listSigningTemplates(array('documentId' => $documentId));
        self::assertCount(1, $list->getSigningTemplates());
        self::assertSame($template->getId(), $list->getSigningTemplates()[0]->getId());
        self::assertFalse($list->hasMore());

        $byNameAndRole = self::$client->listSigningTemplates(array(
            'name' => $template->getName(),
            'role' => 'employee',
            'metadata' => array('source' => 'php-sdk-acceptance'),
            'limit' => 100,
        ));
        $ids = array();
        foreach ($byNameAndRole->getSigningTemplates() as $item) {
            $ids[] = $item->getId();
        }
        self::assertContains($template->getId(), $ids);

        $otherRole = self::$client->listSigningTemplates(array(
            'documentId' => $documentId,
            'role' => 'no-such-role',
        ));
        self::assertSame(array(), $otherRole->getSigningTemplates());
    }

    /**
     * @depends testGetSigningTemplateAndListSigningTemplatesReturnTheSigningTemplate
     */
    public function testUpdateSigningTemplateChangesTheNameAndTheMetadataAndKeepsTheDocuments(): void
    {
        $template = self::template();

        $updated = self::$client->updateSigningTemplate($template->getId(), array(
            'name' => 'PHP SDK Acceptance Renamed',
            'metadata' => array('source' => 'php-sdk-acceptance', 'round' => '2'),
        ));

        self::assertSame('PHP SDK Acceptance Renamed', $updated->getName());
        self::assertSame(array('source' => 'php-sdk-acceptance', 'round' => '2'), $updated->getMetadata());
        self::assertSame(
            $template->getDocuments()[0]->getDocumentId(),
            $updated->getDocuments()[0]->getDocumentId()
        );
        self::assertInstanceOf(DateTimeImmutable::class, $updated->getUpdatedAt());
    }

    /**
     * @depends testUpdateSigningTemplateChangesTheNameAndTheMetadataAndKeepsTheDocuments
     */
    public function testUpdateSigningTemplateRejectsARequestWithoutAFieldToChange(): void
    {
        try {
            self::$client->updateSigningTemplate(self::template()->getId(), array());
            self::fail('Expected an update without a field to change to throw.');
        } catch (ApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
        }
    }

    /**
     * @depends testUpdateSigningTemplateChangesTheNameAndTheMetadataAndKeepsTheDocuments
     */
    public function testCreateSigningTemplateEnvelopeCreatesAnUnsentEnvelopeWithTheTemplateIdAndVersionOne(): void
    {
        $template = self::template();
        $stamp = time() . '-' . bin2hex(random_bytes(4));

        self::$envelope = self::$client->createSigningTemplateEnvelope($template->getId(), array(
            'requesterName' => 'PDFGate PHP SDK Acceptance Tests',
            'metadata' => array('source' => 'php-sdk-acceptance'),
            'documents' => array(
                array(
                    'documentId' => $template->getDocuments()[0]->getDocumentId(),
                    'recipients' => array(
                        array(
                            'role' => 'employee',
                            'email' => 'php-template-employee-' . $stamp . '@example.com',
                            'name' => 'Anna Smith',
                            'embedded' => true,
                        ),
                        array(
                            'role' => 'manager',
                            'email' => 'php-template-manager-' . $stamp . '@example.com',
                            'name' => 'John Doe',
                            'embedded' => true,
                        ),
                    ),
                ),
            ),
        ));
        $envelope = self::$envelope;

        self::assertSame(EnvelopeStatus::CREATED, $envelope->getStatus());
        $envelopeTemplate = $envelope->getTemplate();
        self::assertNotNull($envelopeTemplate);
        self::assertSame($template->getId(), $envelopeTemplate->getId());
        self::assertSame(1, $envelopeTemplate->getVersion());
        self::assertCount(1, $envelope->getDocuments());
        self::assertNotSame(
            $template->getDocuments()[0]->getDocumentId(),
            $envelope->getDocuments()[0]->getSourceDocumentId()
        );
        self::assertCount(2, $envelope->getDocuments()[0]->getRecipients());

        $fetchedEnvelopeTemplate = self::$client->getEnvelope($envelope->getId())->getTemplate();
        self::assertNotNull($fetchedEnvelopeTemplate);
        self::assertSame($template->getId(), $fetchedEnvelopeTemplate->getId());
        self::assertSame(1, $fetchedEnvelopeTemplate->getVersion());

        $fetchedTemplate = self::$client->getSigningTemplate($template->getId());
        self::assertSame(1, $fetchedTemplate->getVersion());
    }

    /**
     * @depends testCreateSigningTemplateEnvelopeCreatesAnUnsentEnvelopeWithTheTemplateIdAndVersionOne
     */
    public function testCreateSigningTemplateEnvelopeRejectsARoleThatHasNoRecipient(): void
    {
        $template = self::template();

        try {
            $created = self::$client->createSigningTemplateEnvelope($template->getId(), array(
                'requesterName' => 'PDFGate PHP SDK Acceptance Tests',
                'documents' => array(
                    array(
                        'documentId' => $template->getDocuments()[0]->getDocumentId(),
                        'recipients' => array(
                            array(
                                'role' => 'employee',
                                'email' => 'php-template-refused-' . time() . '-' . bin2hex(random_bytes(4)) . '@example.com',
                                'name' => 'Anna Smith',
                                'embedded' => true,
                            ),
                        ),
                    ),
                ),
            ));
            self::$client->deleteEnvelope($created->getId());
            self::fail('Expected a role that has no recipient to throw.');
        } catch (ApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
        }
    }

    /**
     * @depends testCreateSigningTemplateEnvelopeCreatesAnUnsentEnvelopeWithTheTemplateIdAndVersionOne
     */
    public function testUpdateSigningTemplateReplacesTheDocumentsWithNewCopies(): void
    {
        $template = self::template();
        $envelope = self::envelope();

        self::$secondSourceDocument = self::$client->generatePdf(array(
            'html' => sprintf(self::SOURCE_HTML, 'Employment contract, second edition'),
            'enableFormFields' => true,
            'metadata' => array('suite' => 'acceptance-signing-template-source'),
        ));

        $updated = self::$client->updateSigningTemplate($template->getId(), array(
            'documents' => array(
                array('sourceDocumentId' => self::$secondSourceDocument->getId(), 'name' => 'Contract v2'),
            ),
        ));

        self::assertCount(1, $updated->getDocuments());
        self::assertSame('Contract v2', $updated->getDocuments()[0]->getName());
        self::assertNotSame(
            $template->getDocuments()[0]->getDocumentId(),
            $updated->getDocuments()[0]->getDocumentId()
        );
        // The version only moves when an envelope is created from the new state.
        self::assertSame(1, $updated->getVersion());

        $unchangedEnvelopeTemplate = self::$client->getEnvelope($envelope->getId())->getTemplate();
        self::assertNotNull($unchangedEnvelopeTemplate);
        self::assertSame($template->getId(), $unchangedEnvelopeTemplate->getId());
        self::assertSame(1, $unchangedEnvelopeTemplate->getVersion());
    }

    /**
     * @depends testUpdateSigningTemplateReplacesTheDocumentsWithNewCopies
     */
    public function testDeleteSigningTemplateRemovesTheSigningTemplateAndKeepsTheEnvelope(): void
    {
        $template = self::template();
        $envelope = self::envelope();

        self::$client->deleteSigningTemplate($template->getId());
        self::$template = null;

        try {
            self::$client->getSigningTemplate($template->getId());
            self::fail('Expected reading a deleted signing template to throw.');
        } catch (ApiException $exception) {
            self::assertSame(404, $exception->getStatusCode());
        }

        $keptEnvelopeTemplate = self::$client->getEnvelope($envelope->getId())->getTemplate();
        self::assertNotNull($keptEnvelopeTemplate);
        self::assertSame($template->getId(), $keptEnvelopeTemplate->getId());
        self::assertSame(1, $keptEnvelopeTemplate->getVersion());
    }

    private static function template(): PdfGateSigningTemplate
    {
        if (self::$template === null) {
            self::fail('The signing template was not created.');
        }

        return self::$template;
    }

    private static function envelope(): PdfGateEnvelope
    {
        if (self::$envelope === null) {
            self::fail('The envelope was not created.');
        }

        return self::$envelope;
    }

    /**
     * Runs one cleanup call and reports the call when it fails.
     */
    private static function cleanUp(string $what, callable $call): void
    {
        try {
            $call();
        } catch (ApiException $exception) {
            fwrite(STDERR, sprintf(
                "Signing template acceptance cleanup: %s failed with status %d.\n",
                $what,
                $exception->getStatusCode()
            ));
        }
    }
}
