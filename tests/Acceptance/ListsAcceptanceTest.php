<?php

declare(strict_types=1);

namespace PdfGate\Tests\Acceptance;

use DateTimeImmutable;
use PdfGate\Dto\PdfGateDocumentMetadata;
use PdfGate\Dto\PdfGateEnvelope;
use PdfGate\Dto\PdfGateRecipient;
use PdfGate\Dto\WebhookResponse;
use PdfGate\Enum\EnvelopeSource;
use PdfGate\Enum\EnvelopeStatus;
use PdfGate\Enum\StoredSignatureStatus;
use PdfGate\Enum\WebhookEventType;
use PdfGate\Enum\WebhookStatus;
use PdfGate\Exception\ApiException;
use PdfGate\PdfGateClient;
use PHPUnit\Framework\TestCase;

/**
 * The lists of documents, envelopes, recipients and webhooks.
 *
 * The recipient of the envelope is embedded and the envelope is never sent,
 * so no emails are delivered. Everything the test creates is removed at the
 * end.
 */
final class ListsAcceptanceTest extends TestCase
{
    private const SOURCE_HTML = <<<'HTML'
<html>
<body style="font-family: Arial, sans-serif; padding: 40px;">
  <h2>%s</h2>
  <input type="text" name="full_name" style="width: 300px; height: 30px;" />
  <pdfgate-signature-field name="signature" style="width: 200px; height: 60px;"></pdfgate-signature-field>
</body>
</html>
HTML;

    /** @var PdfGateClient */
    private static $client;

    /**
     * One value per run, stored in the metadata of everything the test
     * creates, so the lists of the test hold its own records only.
     *
     * @var string
     */
    private static $run;

    /** @var DateTimeImmutable */
    private static $startedAt;

    /** @var list<PdfGateDocumentMetadata> */
    private static $documents = array();

    /** @var PdfGateRecipient|null */
    private static $recipient;

    /** @var PdfGateEnvelope|null */
    private static $envelope;

    /** @var WebhookResponse|null */
    private static $webhook;

    public static function setUpBeforeClass(): void
    {
        $apiKey = getenv('PDFGATE_API_KEY');

        if (!$apiKey) {
            self::markTestSkipped('Set PDFGATE_API_KEY to run acceptance tests.');
        }

        self::$client = new PdfGateClient($apiKey);
        self::$run = 'php-sdk-lists-' . time() . '-' . bin2hex(random_bytes(4));
        self::$startedAt = new DateTimeImmutable('-60 seconds');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$client === null) {
            return;
        }

        // Every step is tried, so one failed call leaves nothing else behind.
        if (self::$webhook !== null) {
            $webhookId = self::$webhook->getId();
            self::cleanUp('delete webhook ' . $webhookId, static function () use ($webhookId): void {
                self::$client->deleteWebhook($webhookId);
            });
        }

        if (self::$envelope !== null) {
            $envelopeId = self::$envelope->getId();
            self::cleanUp('void envelope ' . $envelopeId, static function () use ($envelopeId): void {
                self::$client->voidEnvelope($envelopeId, 'Acceptance test cleanup');
            });
            self::cleanUp('delete envelope ' . $envelopeId, static function () use ($envelopeId): void {
                self::$client->deleteEnvelope($envelopeId);
            });
        }

        if (self::$recipient !== null) {
            $recipientId = self::$recipient->getId();
            self::cleanUp('delete recipient ' . $recipientId, static function () use ($recipientId): void {
                self::$client->deleteRecipient($recipientId);
            });
        }

        foreach (self::$documents as $document) {
            $documentId = $document->getId();
            self::cleanUp('delete document ' . $documentId, static function () use ($documentId): void {
                self::$client->deleteDocument($documentId);
            });
        }
    }

    public function testListDocumentsPagesThroughTheDocumentsOfAMetadataFilterNewestFirst(): void
    {
        foreach (array(1, 2, 3) as $number) {
            self::$documents[] = self::$client->generatePdf(array(
                'html' => sprintf(self::SOURCE_HTML, 'List test ' . $number),
                'enableFormFields' => true,
                'metadata' => array('run' => self::$run, 'number' => $number, 'even' => $number % 2 === 0),
            ));
        }
        $newestFirst = array_reverse(self::ids(self::$documents));

        $all = self::$client->listDocuments(array('metadata' => array('run' => self::$run)));
        self::assertSame($newestFirst, self::ids($all->getDocuments()));
        self::assertFalse($all->hasMore());
        self::assertNull($all->getDocuments()[0]->getFileUrl());
        self::assertSame('from_html', $all->getDocuments()[0]->getType());
        self::assertSame('completed', $all->getDocuments()[0]->getStatus());
        self::assertNotSame('', $all->getDocuments()[0]->getCreatedAt());
        $listedMetadata = $all->getDocuments()[0]->getMetadata();
        self::assertIsArray($listedMetadata);
        self::assertSame(self::$run, $listedMetadata['run']);
        self::assertGreaterThan(0, (int) $all->getDocuments()[0]->getSize());
        self::assertNotNull($all->getDocuments()[0]->getExpiresAt());

        $first = self::$client->listDocuments(array('metadata' => array('run' => self::$run), 'limit' => 2));
        self::assertSame(array_slice($newestFirst, 0, 2), self::ids($first->getDocuments()));
        self::assertTrue($first->hasMore());

        $second = self::$client->listDocuments(array(
            'metadata' => array('run' => self::$run),
            'limit' => 2,
            'startingAfter' => $first->getDocuments()[1]->getId(),
        ));
        self::assertSame(array_slice($newestFirst, 2), self::ids($second->getDocuments()));
        self::assertFalse($second->hasMore());
    }

    /**
     * @depends testListDocumentsPagesThroughTheDocumentsOfAMetadataFilterNewestFirst
     */
    public function testListDocumentsFiltersByMetadataNumbersAndBooleansTypeStatusAndDates(): void
    {
        $byNumber = self::$client->listDocuments(array('metadata' => array('run' => self::$run, 'number' => 2)));
        self::assertSame(array(self::$documents[1]->getId()), self::ids($byNumber->getDocuments()));

        $byBoolean = self::$client->listDocuments(array('metadata' => array('run' => self::$run, 'even' => false)));
        self::assertCount(2, $byBoolean->getDocuments());

        $byType = self::$client->listDocuments(array(
            'metadata' => array('run' => self::$run),
            'type' => array('from_html', 'uploaded'),
            'status' => array('completed'),
            'createdAfter' => self::$startedAt,
        ));
        self::assertCount(3, $byType->getDocuments());

        $otherType = self::$client->listDocuments(array(
            'metadata' => array('run' => self::$run),
            'type' => array('flattened'),
        ));
        self::assertSame(array(), $otherType->getDocuments());

        $before = self::$client->listDocuments(array(
            'metadata' => array('run' => self::$run),
            'createdBefore' => self::$startedAt,
        ));
        self::assertSame(array(), $before->getDocuments());
        self::assertFalse($before->hasMore());

        // A date given as a string is sent as it is.
        $afterString = self::$client->listDocuments(array(
            'metadata' => array('run' => self::$run),
            'createdAfter' => self::$startedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d'),
        ));
        self::assertCount(3, $afterString->getDocuments());
    }

    public function testListDocumentsPassesOnTheRefusalOfTheApi(): void
    {
        try {
            self::$client->listDocuments(array('startingAfter' => 'abc'));
            self::fail('Expected the API to refuse a startingAfter that is not an ID.');
        } catch (ApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
            self::assertStringContainsString('startingAfter', $exception->getResponseBody());
        }

        try {
            self::$client->listDocuments(array('limit' => 101));
            self::fail('Expected the API to refuse a limit above 100.');
        } catch (ApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
        }
    }

    /**
     * @depends testListDocumentsPagesThroughTheDocumentsOfAMetadataFilterNewestFirst
     */
    public function testListEnvelopesFindsAnEnvelopeByItsMetadataStatusRecipientAndDocument(): void
    {
        self::$recipient = self::$client->createRecipient(array(
            'email' => self::$run . '@example.com',
            'name' => 'PHP SDK Lists',
            'metadata' => array('run' => self::$run),
        ));
        $recipient = self::$recipient;
        $sourceDocumentId = self::$documents[0]->getId();

        // The recipient is embedded and the envelope is never sent, so no emails are delivered.
        self::$envelope = self::$client->createEnvelope(array(
            'requesterName' => 'PDFGate PHP SDK Acceptance Tests',
            'documents' => array(
                array(
                    'sourceDocumentId' => $sourceDocumentId,
                    'name' => 'List test',
                    'recipients' => array(
                        array('recipientId' => $recipient->getId(), 'embedded' => true),
                    ),
                ),
            ),
            'metadata' => array('run' => self::$run),
        ));
        $envelope = self::$envelope;

        $queries = array(
            array('metadata' => array('run' => self::$run)),
            array(
                'metadata' => array('run' => self::$run),
                'status' => array(EnvelopeStatus::CREATED, EnvelopeStatus::IN_PROGRESS),
                'source' => EnvelopeSource::API,
            ),
            array('recipientId' => $recipient->getId()),
            array('recipientEmail' => $recipient->getEmail()),
            array(
                'metadata' => array('run' => self::$run),
                'documentId' => $sourceDocumentId,
                'createdAfter' => self::$startedAt,
            ),
        );

        foreach ($queries as $index => $query) {
            $list = self::$client->listEnvelopes($query);
            self::assertSame(array($envelope->getId()), self::ids($list->getEnvelopes()), 'query ' . $index);
            self::assertFalse($list->hasMore(), 'query ' . $index);
        }

        $listed = self::$client->listEnvelopes(array('metadata' => array('run' => self::$run)))->getEnvelopes()[0];
        self::assertSame(EnvelopeStatus::CREATED, $listed->getStatus());
        self::assertSame(array('run' => self::$run), $listed->getMetadata());
        $fields = $listed->getDocuments()[0]->getRecipients()[0]->getFields();
        self::assertNotEmpty($fields);
        foreach ($fields as $field) {
            // A listed envelope has the name and the type of a field only.
            self::assertNotSame('', $field->getName());
            self::assertNotSame('', $field->getType());
            self::assertNull($field->getValue());
            self::assertNull($field->isChecked());
            self::assertNull($field->getSource());
        }

        $completed = self::$client->listEnvelopes(array(
            'metadata' => array('run' => self::$run),
            'status' => array(EnvelopeStatus::COMPLETED),
        ));
        self::assertSame(array(), $completed->getEnvelopes());

        $fromDashboard = self::$client->listEnvelopes(array(
            'metadata' => array('run' => self::$run),
            'source' => EnvelopeSource::DASHBOARD,
        ));
        self::assertSame(array(), $fromDashboard->getEnvelopes());
    }

    /**
     * @depends testListEnvelopesFindsAnEnvelopeByItsMetadataStatusRecipientAndDocument
     */
    public function testListRecipientsFiltersByEmailNameMetadataAndEnvelope(): void
    {
        $recipient = self::recipient();
        $envelope = self::envelope();

        $queries = array(
            array('metadata' => array('run' => self::$run)),
            array('email' => strtoupper($recipient->getEmail())),
            array('name' => 'PHP SDK Lists', 'metadata' => array('run' => self::$run)),
            array('envelopeId' => $envelope->getId()),
        );

        foreach ($queries as $index => $query) {
            $list = self::$client->listRecipients($query);
            self::assertSame(array($recipient->getId()), self::ids($list->getRecipients()), 'query ' . $index);
            self::assertFalse($list->hasMore(), 'query ' . $index);
        }

        $withSignature = self::$client->listRecipients(array(
            'metadata' => array('run' => self::$run),
            'signatureStatus' => array(StoredSignatureStatus::ACTIVE, StoredSignatureStatus::PENDING),
        ));
        self::assertSame(array(), $withSignature->getRecipients());
    }

    public function testListWebhooksFindsAWebhookByItsUrlStatusAndEventType(): void
    {
        $url = 'https://example.com/pdfgate-hook-' . self::$run;
        self::$webhook = self::$client->createWebhook(array(
            'url' => $url,
            'eventTypes' => array(
                WebhookEventType::ENVELOPE_COMPLETED,
                WebhookEventType::ENVELOPE_SENT,
            ),
            'description' => 'PHP SDK acceptance test',
        ));
        $webhook = self::$webhook;

        $queries = array(
            array('url' => $url),
            array('url' => $url . '/'),
            array(
                'url' => $url,
                'status' => array(WebhookStatus::ACTIVE),
                'eventType' => array(WebhookEventType::ENVELOPE_SENT, WebhookEventType::ENVELOPE_VOIDED),
            ),
        );

        foreach ($queries as $index => $query) {
            $list = self::$client->listWebhooks($query);
            self::assertSame(array($webhook->getId()), self::ids($list->getWebhooks()), 'query ' . $index);
            self::assertFalse($list->hasMore(), 'query ' . $index);
            // The secret is not returned outside of creation.
            self::assertNull($list->getWebhooks()[0]->getSecret());
        }

        $otherEvent = self::$client->listWebhooks(array(
            'url' => $url,
            'eventType' => array(WebhookEventType::ENVELOPE_VOIDED),
        ));
        self::assertSame(array(), $otherEvent->getWebhooks());

        $page = self::$client->listWebhooks(array('limit' => 1));
        self::assertCount(1, $page->getWebhooks());
    }

    private static function recipient(): PdfGateRecipient
    {
        if (self::$recipient === null) {
            self::fail('The recipient was not created.');
        }

        return self::$recipient;
    }

    private static function envelope(): PdfGateEnvelope
    {
        if (self::$envelope === null) {
            self::fail('The envelope was not created.');
        }

        return self::$envelope;
    }

    /**
     * The IDs of the given records, in their order.
     *
     * @param list<PdfGateDocumentMetadata|PdfGateEnvelope|PdfGateRecipient|WebhookResponse> $records
     * @return list<string>
     */
    private static function ids(array $records): array
    {
        $ids = array();
        foreach ($records as $record) {
            $ids[] = $record->getId();
        }

        return $ids;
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
                "Lists acceptance cleanup: %s failed with status %d.\n",
                $what,
                $exception->getStatusCode()
            ));
        }
    }
}
