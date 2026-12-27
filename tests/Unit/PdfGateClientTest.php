<?php

declare(strict_types=1);

namespace PdfGate\Tests\Unit;

use PdfGate\Dto\EmbedLinkResponse;
use PdfGate\Dto\PdfGateBranding;
use PdfGate\Dto\PdfGateEnvelope;
use PdfGate\Dto\PdfGateDocumentMetadata;
use PdfGate\Dto\PdfGateRecipient;
use PdfGate\Dto\WebhookResponse;
use PdfGate\Enum\DocumentFieldType;
use PdfGate\Enum\DocumentRecipientStatus;
use PdfGate\Enum\EnvelopeDocumentStatus;
use PdfGate\Enum\EnvelopeStatus;
use PdfGate\Enum\SignatureAdoptionMethod;
use PdfGate\Enum\StoredSignatureStatus;
use PdfGate\Enum\WebhookEventType;
use PdfGate\Enum\WebhookStatus;
use PdfGate\Exception\ApiException;
use PdfGate\Exception\InvalidArgumentException;
use PdfGate\Exception\InvalidConfigurationException;
use PdfGate\Exception\TransportException;
use PdfGate\Http\HttpRequest;
use PdfGate\Http\HttpResponse;
use PdfGate\Http\HttpTransportInterface;
use PdfGate\PdfGateClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PdfGateClientTest extends TestCase
{
    public function testConstructorRejectsEmptyApiKey(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        new PdfGateClient('   ');
    }

    public function testGeneratePdfEnforcesJsonResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulGenerateResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->generatePdf(array('url' => 'https://example.com'));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/v1/generate/pdf', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(true, $request->getJsonBody()['jsonResponse']);
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertSame('https://api-sandbox.pdfgate.com/v1/generate/pdf', $request->getUrl());
    }

    public function testGeneratePdfReturnsTypedResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulGenerateResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->generatePdf(array('html' => '<p>Hello</p>'));

        self::assertInstanceOf(PdfGateDocumentMetadata::class, $response);
        self::assertSame('6642381c5c61', $response->getId());
        self::assertSame('completed', $response->getStatus());
        self::assertSame('from_html', $response->getType());
        self::assertSame('https://api.pdfgate.com/file/open/token', $response->getFileUrl());
        self::assertSame(1620006, $response->getSize());
        self::assertSame('2024-02-13T15:56:12.607Z', $response->getCreatedAt());
        self::assertNull($response->getDerivedFrom());
    }

    public function testGeneratePdfAllowsMissingOptionalFileUrlInResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulGenerateResponseWithoutFileUrlBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->generatePdf(array('html' => '<p>Hello</p>'));

        self::assertSame(null, $response->getFileUrl());
    }

    public function testLiveApiKeyUsesProductionBaseUrl(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulGenerateResponseBody()));
        $client = PdfGateClient::createWithTransport('live_key_123', $transport);

        $client->generatePdf(array('html' => '<p>Prod</p>'));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('https://api.pdfgate.com/v1/generate/pdf', $request->getUrl());
    }

    public function testTestApiKeyUsesSandboxBaseUrl(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulGenerateResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->generatePdf(array('html' => '<p>Sandbox</p>'));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('https://api-sandbox.pdfgate.com/v1/generate/pdf', $request->getUrl());
    }

    public function testConstructorRejectsUnknownApiKeyPrefix(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        new PdfGateClient('invalid_key_prefix');
    }

    public function testNon2xxResponsesThrowApiExceptionWithStatusAndTruncatedBody(): void
    {
        $body = str_repeat('x', 1500);
        $transport = new RecordingTransport(new HttpResponse(401, $body));
        $client = PdfGateClient::createWithTransport('test_invalid', $transport);

        try {
            $client->generatePdf(array('url' => 'https://example.com'));
            self::fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            self::assertSame(401, $e->getStatusCode());
            self::assertLessThanOrEqual(1027, strlen($e->getResponseBody()));
            self::assertStringEndsWith('...', $e->getResponseBody());
            self::assertStringContainsString($e->getResponseBody(), $e->getMessage());
        }
    }

    public function testTransportFailuresAreWrappedWithOriginalCause(): void
    {
        $previous = new RuntimeException('socket failure');
        $transport = new ThrowingTransport($previous);
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        try {
            $client->generatePdf(array('html' => '<p>Test</p>'));
            self::fail('Expected TransportException was not thrown.');
        } catch (TransportException $e) {
            self::assertSame($previous, $e->getPrevious());
            self::assertStringContainsString('POST https://api-sandbox.pdfgate.com/v1/generate/pdf', $e->getMessage());
            self::assertStringContainsString('RuntimeException: socket failure', $e->getMessage());
        }
    }

    public function testGeneratePdfForwardsArrayFieldsVerbatimAndEnforcesJsonResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulGenerateResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->generatePdf(array(
            'html' => '<p>Hello</p>',
            'pageSizeType' => 'a4',
            'margin' => array('top' => '10px', 'bottom' => '12px', 'left' => '8px', 'right' => '8px'),
            'clickSelectorChainSetup' => array(
                'ignoreFailingChains' => true,
                'chains' => array(
                    array('selectors' => array('#cookieDialog')),
                    array('selectors' => array('.popupClose')),
                ),
            ),
            'metadata' => array('env' => 'test'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('<p>Hello</p>', $request->getJsonBody()['html']);
        self::assertSame('a4', $request->getJsonBody()['pageSizeType']);
        self::assertSame(
            array(
                'top' => '10px',
                'bottom' => '12px',
                'left' => '8px',
                'right' => '8px',
            ),
            $request->getJsonBody()['margin']
        );
        self::assertSame(array('env' => 'test'), $request->getJsonBody()['metadata']);
        self::assertSame(true, $request->getJsonBody()['jsonResponse']);
    }

    public function testUploadFileWithUrlUsesUploadPath(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulUploadResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->uploadFile(array(
            'url' => 'https://example.com/input.pdf',
            'preSignedUrlExpiresIn' => 1200,
            'metadata' => array('env' => 'test'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/upload', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('https://api-sandbox.pdfgate.com/upload', $request->getUrl());
        self::assertSame('https://example.com/input.pdf', $request->getJsonBody()['url']);
        self::assertSame(1200, $request->getJsonBody()['preSignedUrlExpiresIn']);
        self::assertSame(array('env' => 'test'), $request->getJsonBody()['metadata']);
        self::assertNull($request->getMultipartBody());
    }

    public function testUploadFileWithFileUsesMultipart(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulUploadResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);
        $file = new \CURLFile(__FILE__, 'application/pdf', 'source.pdf');

        $client->uploadFile(array(
            'file' => $file,
            'preSignedUrlExpiresIn' => 1200,
            'metadata' => array('env' => 'test'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/upload', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('https://api-sandbox.pdfgate.com/upload', $request->getUrl());
        self::assertNull($request->getJsonBody());
        self::assertSame($file, $request->getMultipartBody()['file']);
        self::assertSame(1200, $request->getMultipartBody()['preSignedUrlExpiresIn']);
        self::assertSame(array('env' => 'test'), $request->getMultipartBody()['metadata']);
    }

    public function testUploadFilePrioritizesFileOverUrlWhenBothProvided(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulUploadResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);
        $file = new \CURLFile(__FILE__, 'application/pdf', 'source.pdf');

        $client->uploadFile(array(
            'file' => $file,
            'url' => 'https://example.com/ignored.pdf',
            'metadata' => array('env' => 'test'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertNull($request->getJsonBody());
        self::assertSame($file, $request->getMultipartBody()['file']);
        self::assertArrayNotHasKey('url', $request->getMultipartBody());
    }

    public function testUploadFileReturnsTypedResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulUploadResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->uploadFile(array('url' => 'https://example.com/input.pdf'));

        self::assertInstanceOf(PdfGateDocumentMetadata::class, $response);
        self::assertSame('6642381c5c61', $response->getId());
        self::assertSame('completed', $response->getStatus());
        self::assertSame('uploaded', $response->getType());
        self::assertSame('https://api.pdfgate.com/file/open/token', $response->getFileUrl());
        self::assertSame(1620006, $response->getSize());
        self::assertSame('2024-02-13T15:56:12.607Z', $response->getCreatedAt());
        self::assertSame('68f920bacfe16de217f019as', $response->getDerivedFrom());
    }

    public function testFlattenPdfEnforcesJsonResponseAndUsesFlattenPath(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulFlattenResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->flattenPdf(array('documentId' => '68f920bacfe16de217f019as'));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/forms/flatten', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('68f920bacfe16de217f019as', $request->getJsonBody()['documentId']);
        self::assertSame(true, $request->getJsonBody()['jsonResponse']);
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertSame('https://api-sandbox.pdfgate.com/forms/flatten', $request->getUrl());
    }

    public function testFlattenPdfReturnsTypedResponseWithDerivedFrom(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulFlattenResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->flattenPdf(array('documentId' => '68f920bacfe16de217f019as'));

        self::assertInstanceOf(PdfGateDocumentMetadata::class, $response);
        self::assertSame('6642381c5c61', $response->getId());
        self::assertSame('completed', $response->getStatus());
        self::assertSame('flattened', $response->getType());
        self::assertSame('https://api.pdfgate.com/file/open/token', $response->getFileUrl());
        self::assertSame(1620006, $response->getSize());
        self::assertSame('2024-02-13T15:56:12.607Z', $response->getCreatedAt());
        self::assertSame('68f920bacfe16de217f019as', $response->getDerivedFrom());
    }

    public function testFlattenPdfForwardsOptionalFieldsVerbatimAndEnforcesJsonResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulFlattenResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->flattenPdf(array(
            'documentId' => '68f920bacfe16de217f019as',
            'preSignedUrlExpiresIn' => 1200,
            'metadata' => array('env' => 'test'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('68f920bacfe16de217f019as', $request->getJsonBody()['documentId']);
        self::assertSame(1200, $request->getJsonBody()['preSignedUrlExpiresIn']);
        self::assertSame(array('env' => 'test'), $request->getJsonBody()['metadata']);
        self::assertSame(true, $request->getJsonBody()['jsonResponse']);
    }

    public function testWatermarkPdfEnforcesJsonResponseAndUsesWatermarkPath(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulWatermarkResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->watermarkPdf(array(
            'documentId' => '68f920bacfe16de217f019as',
            'type' => 'text',
            'text' => 'My watermark!',
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/watermark/pdf', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(null, $request->getJsonBody());
        self::assertSame(true, $request->getMultipartBody()['jsonResponse']);
        self::assertSame('https://api-sandbox.pdfgate.com/watermark/pdf', $request->getUrl());
    }

    public function testWatermarkPdfForcesJsonResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulWatermarkResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);
        $watermarkFile = new \CURLFile(__FILE__);

        $client->watermarkPdf(array(
            'documentId' => '68f920bacfe16de217f019as',
            'type' => 'image',
            'watermark' => $watermarkFile,
            'opacity' => 0.2,
            'rotate' => 30,
            'xPosition' => 10,
            'yPosition' => 20,
            'imageWidth' => 150,
            'imageHeight' => 90,
            'metadata' => array('env' => 'test'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(true, $request->getMultipartBody()['jsonResponse']);
    }

    public function testWatermarkPdfReturnsTypedResponseWithDerivedFrom(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulWatermarkResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->watermarkPdf(array(
            'documentId' => '68f920bacfe16de217f019as',
            'type' => 'text',
            'text' => 'My watermark!',
        ));

        self::assertInstanceOf(PdfGateDocumentMetadata::class, $response);
        self::assertSame('6642381c5c61', $response->getId());
        self::assertSame('completed', $response->getStatus());
        self::assertSame('watermarked', $response->getType());
        self::assertSame('https://api.pdfgate.com/file/open/token', $response->getFileUrl());
        self::assertSame(1620006, $response->getSize());
        self::assertSame('2024-02-13T15:56:12.607Z', $response->getCreatedAt());
        self::assertSame('68f920bacfe16de217f019as', $response->getDerivedFrom());
    }

    public function testGetDocumentUsesGetEndpointAndAuthHeader(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulGetDocumentResponseWithoutTypeBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->getDocument('68f920bacfe16de217f019as');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/document/68f920bacfe16de217f019as', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertSame('https://api-sandbox.pdfgate.com/document/68f920bacfe16de217f019as', $request->getUrl());
        self::assertSame(null, $request->getJsonBody());
        self::assertSame(null, $request->getMultipartBody());
    }

    public function testGetDocumentAppendsQueryParameters(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulGetDocumentResponseWithoutTypeBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->getDocument('68f920bacfe16de217f019as', array('preSignedUrlExpiresIn' => 1200));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            'https://api-sandbox.pdfgate.com/document/68f920bacfe16de217f019as?preSignedUrlExpiresIn=1200',
            $request->getUrl()
        );
    }

    public function testGetDocumentEncodesPathSegment(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulGetDocumentResponseWithoutTypeBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->getDocument('doc/id with spaces');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/document/doc%2Fid%20with%20spaces', parse_url($request->getUrl(), PHP_URL_PATH));
    }

    public function testGetDocumentReturnsTypedResponseWhenTypeMissing(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulGetDocumentResponseWithoutTypeBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->getDocument('68f920bacfe16de217f019as');

        self::assertInstanceOf(PdfGateDocumentMetadata::class, $response);
        self::assertSame('6642381c5c61', $response->getId());
        self::assertSame('completed', $response->getStatus());
        self::assertSame(null, $response->getType());
        self::assertSame('https://api.pdfgate.com/file/open/token', $response->getFileUrl());
        self::assertSame(1620006, $response->getSize());
        self::assertSame('2024-02-13T15:56:12.607Z', $response->getCreatedAt());
    }

    public function testGetDocumentThrowsApiExceptionOnNon2xx(): void
    {
        $transport = new RecordingTransport(new HttpResponse(404, '{"error":"not found"}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('status 404');

        $client->getDocument('missing_doc');
    }

    public function testCreateEnvelopeSerializesNestedPayloadAndBuildsTypedResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulCreateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->createEnvelope(array(
            'requesterName' => 'John Doe',
            'documents' => array(
                array(
                    'sourceDocumentId' => '6642381c5c61',
                    'name' => 'Employment Agreement',
                    'recipients' => array(
                        array(
                            'email' => 'anna@example.com',
                            'name' => 'Anna Smith',
                            'role' => 'signer',
                        ),
                    ),
                ),
            ),
            'metadata' => array(
                'customerId' => 'cus_123',
                'department' => 'sales',
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/envelope', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('John Doe', $request->getJsonBody()['requesterName']);
        self::assertSame('6642381c5c61', $request->getJsonBody()['documents'][0]['sourceDocumentId']);
        self::assertSame('Employment Agreement', $request->getJsonBody()['documents'][0]['name']);
        self::assertSame('anna@example.com', $request->getJsonBody()['documents'][0]['recipients'][0]['email']);
        self::assertSame('Anna Smith', $request->getJsonBody()['documents'][0]['recipients'][0]['name']);
        self::assertSame('signer', $request->getJsonBody()['documents'][0]['recipients'][0]['role']);
        self::assertSame(array('customerId' => 'cus_123', 'department' => 'sales'), $request->getJsonBody()['metadata']);

        self::assertInstanceOf(PdfGateEnvelope::class, $response);
        self::assertSame('69c0fa44f83ca6a7015f1c8c', $response->getId());
        self::assertSame(EnvelopeStatus::CREATED, $response->getStatus());
        self::assertSame('2024-02-13T15:56:12+00:00', $response->getCreatedAt()->format(DATE_ATOM));
        self::assertSame(array('customerId' => 'cus_123', 'department' => 'sales'), $response->getMetadata());
        self::assertCount(1, $response->getDocuments());
        self::assertSame(EnvelopeDocumentStatus::PENDING, $response->getDocuments()[0]->getStatus());
        self::assertSame('69bd87a32da418e6c4d2azze', $response->getDocuments()[0]->getSourceDocumentId());
        self::assertCount(1, $response->getDocuments()[0]->getRecipients());
        self::assertSame('anna@example.com', $response->getDocuments()[0]->getRecipients()[0]->getEmail());
        self::assertSame(DocumentRecipientStatus::PENDING, $response->getDocuments()[0]->getRecipients()[0]->getStatus());
        self::assertCount(1, $response->getDocuments()[0]->getRecipients()[0]->getFields());
        self::assertSame('signature', $response->getDocuments()[0]->getRecipients()[0]->getFields()[0]->getName());
        self::assertSame(DocumentFieldType::SIGNATURE, $response->getDocuments()[0]->getRecipients()[0]->getFields()[0]->getType());
    }

    public function testCreateEnvelopeForwardsRecipientReminderFields(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulCreateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createEnvelope(array(
            'requesterName' => 'John Doe',
            'documents' => array(
                array(
                    'sourceDocumentId' => '6642381c5c61',
                    'name' => 'Agreement',
                    'recipients' => array(
                        array(
                            'email' => 'anna@example.com',
                            'name' => 'Anna Smith',
                            'reminderIntervalDays' => 2,
                            'reminderAttempts' => 3,
                        ),
                    ),
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        $recipient = $request->getJsonBody()['documents'][0]['recipients'][0];
        self::assertSame(2, $recipient['reminderIntervalDays']);
        self::assertSame(3, $recipient['reminderAttempts']);
    }

    public function testCreateEnvelopeForwardsRecipientIdAndEmbeddedFields(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulCreateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createEnvelope(array(
            'requesterName' => 'John Doe',
            'documents' => array(
                array(
                    'sourceDocumentId' => '6642381c5c61',
                    'name' => 'Agreement',
                    'recipients' => array(
                        array(
                            'recipientId' => 'rcp_123',
                            'embedded' => true,
                        ),
                    ),
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        $recipient = $request->getJsonBody()['documents'][0]['recipients'][0];
        self::assertSame('rcp_123', $recipient['recipientId']);
        self::assertSame(true, $recipient['embedded']);
        self::assertArrayNotHasKey('email', $recipient);
        self::assertArrayNotHasKey('name', $recipient);
    }

    public function testCreateEnvelopeForwardsRecipientSigningOrder(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulCreateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createEnvelope(array(
            'requesterName' => 'John Doe',
            'documents' => array(
                array(
                    'sourceDocumentId' => '6642381c5c61',
                    'name' => 'Agreement',
                    'recipients' => array(
                        array(
                            'email' => 'anna@example.com',
                            'name' => 'Anna Smith',
                            'signingOrder' => 1,
                        ),
                        array(
                            'email' => 'bob@example.com',
                            'name' => 'Bob Jones',
                            'signingOrder' => 2,
                        ),
                    ),
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        $recipients = $request->getJsonBody()['documents'][0]['recipients'];
        self::assertSame(1, $recipients[0]['signingOrder']);
        self::assertSame(2, $recipients[1]['signingOrder']);
    }

    public function testGetEnvelopeParsesRecipientSigningOrderAndActivatedAt(): void
    {
        $body = '{"id":"env_1","status":"in_progress","createdAt":"2024-02-13T15:56:12.607Z","documents":[{"sourceDocumentId":"doc_1","status":"pending","recipients":[{"email":"a@example.com","status":"pending","signingOrder":1,"activatedAt":"2024-02-13T15:56:12.607Z","fields":[]},{"email":"b@example.com","status":"pending","signingOrder":2,"fields":[]},{"email":"c@example.com","status":"pending","fields":[]}]}]}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $envelope = $client->getEnvelope('env_1');

        $recipients = $envelope->getDocuments()[0]->getRecipients();
        self::assertSame(1, $recipients[0]->getSigningOrder());
        self::assertNotNull($recipients[0]->getActivatedAt());
        self::assertSame('2024-02-13T15:56:12+00:00', $recipients[0]->getActivatedAt()->format(DATE_ATOM));
        self::assertSame(2, $recipients[1]->getSigningOrder());
        self::assertNull($recipients[1]->getActivatedAt());
        self::assertNull($recipients[2]->getSigningOrder());
        self::assertNull($recipients[2]->getActivatedAt());
    }

    public function testGetEnvelopeParsesSignedAndAuditLogDocumentIds(): void
    {
        $body = '{"id":"env_1","status":"completed","createdAt":"2024-02-13T15:56:12.607Z","completedAt":"2024-02-14T10:00:00.000Z","documents":[{"sourceDocumentId":"doc_1","signedDocumentId":"doc_signed","auditLogDocumentId":"doc_audit","status":"completed","completedAt":"2024-02-14T10:00:00.000Z","recipients":[{"email":"a@example.com","status":"signed","fields":[]}]}]}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $document = $client->getEnvelope('env_1')->getDocuments()[0];

        self::assertSame('doc_signed', $document->getSignedDocumentId());
        self::assertSame('doc_audit', $document->getAuditLogDocumentId());
    }

    public function testGetEnvelopeLeavesAuditLogDocumentIdNullWhenAbsent(): void
    {
        $body = '{"id":"env_1","status":"in_progress","createdAt":"2024-02-13T15:56:12.607Z","documents":[{"sourceDocumentId":"doc_1","status":"pending","recipients":[{"email":"a@example.com","status":"pending","fields":[]}]}]}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $document = $client->getEnvelope('env_1')->getDocuments()[0];

        self::assertNull($document->getSignedDocumentId());
        self::assertNull($document->getAuditLogDocumentId());
    }

    public function testGetEnvelopeParsesRecipientRecipientId(): void
    {
        $body = '{"id":"env_1","status":"in_progress","createdAt":"2024-02-13T15:56:12.607Z","documents":[{"sourceDocumentId":"doc_1","status":"pending","recipients":[{"email":"a@example.com","status":"pending","recipientId":"rcp_123","fields":[]},{"email":"b@example.com","status":"pending","fields":[]}]}]}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $envelope = $client->getEnvelope('env_1');

        $recipients = $envelope->getDocuments()[0]->getRecipients();
        self::assertSame('rcp_123', $recipients[0]->getRecipientId());
        self::assertNull($recipients[1]->getRecipientId());
    }

    public function testGetEnvelopeParsesRecipientLinksAndFieldTimezoneFields(): void
    {
        $body = '{"id":"env_1","status":"in_progress","createdAt":"2024-02-13T15:56:12.607Z","documents":[{"sourceDocumentId":"doc_1","status":"pending","recipients":[{"email":"a@example.com","status":"pending","signingLink":"https://sign.example/abc","previewLink":"https://preview.example/abc","fields":[{"name":"signature-date","type":"datetime","timezone":"UTC","source":"user","userValue":"2026-01-01T10:00:00","userTimezone":"Europe/Athens"}]}]}]}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $envelope = $client->getEnvelope('env_1');

        $recipient = $envelope->getDocuments()[0]->getRecipients()[0];
        self::assertSame('https://sign.example/abc', $recipient->getSigningLink());
        self::assertSame('https://preview.example/abc', $recipient->getPreviewLink());

        $field = $recipient->getFields()[0];
        self::assertSame('UTC', $field->getTimezone());
        self::assertSame('user', $field->getSource());
        self::assertSame('2026-01-01T10:00:00', $field->getUserValue());
        self::assertSame('Europe/Athens', $field->getUserTimezone());
    }

    public function testCreateEnvelopeOmitsOptionalFieldsRecursively(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulCreateEnvelopeResponseBodyWithoutMetadata()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createEnvelope(array(
            'requesterName' => 'John Doe',
            'documents' => array(
                array(
                    'sourceDocumentId' => '6642381c5c61',
                    'name' => 'Employment Agreement',
                    'recipients' => array(
                        array(
                            'email' => 'anna@example.com',
                            'name' => 'Anna Smith',
                        ),
                    ),
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertArrayNotHasKey('metadata', $request->getJsonBody());
        self::assertArrayNotHasKey('role', $request->getJsonBody()['documents'][0]['recipients'][0]);
    }

    public function testSendEnvelopeUsesSendPathWithEmptyJsonBody(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSendEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->sendEnvelope('69c0fa44f83ca6a7015f1c8c');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/envelope/69c0fa44f83ca6a7015f1c8c/send', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('https://api-sandbox.pdfgate.com/envelope/69c0fa44f83ca6a7015f1c8c/send', $request->getUrl());
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertSame(array(), $request->getJsonBody());
    }

    public function testSendEnvelopeReturnsTypedEnvelopeResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSendEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->sendEnvelope('69c0fa44f83ca6a7015f1c8c');

        self::assertInstanceOf(PdfGateEnvelope::class, $response);
        self::assertSame('69c0fa44f83ca6a7015f1c8c', $response->getId());
        self::assertSame(EnvelopeStatus::IN_PROGRESS, $response->getStatus());
        self::assertCount(1, $response->getDocuments());
        self::assertSame(array('customerId' => 'cus_123', 'department' => 'sales'), $response->getMetadata());
    }

    public function testSendEnvelopeRejectsEmptyEnvelopeId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSendEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Envelope ID cannot be empty.');

        $client->sendEnvelope('   ');
    }

    public function testVoidEnvelopeSendsReasonAndReturnsTypedEnvelopeResponse(): void
    {
        $body = json_encode(array(
            'id' => '69c0fa44f83ca6a7015f1c8c',
            'status' => 'voided',
            'documents' => array(),
            'createdAt' => '2024-02-13T15:56:12.607Z',
            'voidedAt' => '2024-02-20T09:12:45.101Z',
            'voidReason' => 'Contract terms changed',
        ));
        $transport = new RecordingTransport(new HttpResponse(201, (string) $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->voidEnvelope('69c0fa44f83ca6a7015f1c8c', 'Contract terms changed');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/envelope/69c0fa44f83ca6a7015f1c8c/void', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(array('reason' => 'Contract terms changed'), $request->getJsonBody());
        self::assertSame(EnvelopeStatus::VOIDED, $response->getStatus());
        self::assertSame('Contract terms changed', $response->getVoidReason());
        self::assertNotNull($response->getVoidedAt());
    }

    public function testVoidEnvelopeSendsEmptyBodyWithoutReason(): void
    {
        $body = json_encode(array(
            'id' => '69c0fa44f83ca6a7015f1c8c',
            'status' => 'voided',
            'documents' => array(),
            'createdAt' => '2024-02-13T15:56:12.607Z',
        ));
        $transport = new RecordingTransport(new HttpResponse(201, (string) $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->voidEnvelope('69c0fa44f83ca6a7015f1c8c');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(array(), $request->getJsonBody());
    }

    public function testVoidEnvelopeRejectsEmptyEnvelopeId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, '{}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Envelope ID cannot be empty.');

        $client->voidEnvelope('   ');
    }

    public function testDeleteEnvelopeUsesDeleteMethodOnEnvelopePath(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->deleteEnvelope('69c0fa44f83ca6a7015f1c8c');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame('/envelope/69c0fa44f83ca6a7015f1c8c', parse_url($request->getUrl(), PHP_URL_PATH));
    }

    public function testDeleteEnvelopeRejectsEmptyEnvelopeId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Envelope ID cannot be empty.');

        $client->deleteEnvelope('');
    }

    public function testCreateEmbedLinkSendsBodyAndReturnsTypedEmbedLinkResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulEmbedLinkResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->createEmbedLink('69c0fa44f83ca6a7015f1c8c', array(
            'documentId' => '69bd87a32da418e6c4d2azze',
            'recipientId' => 'rcp_123',
            'returnUrl' => 'https://example.com/signed?session=42',
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/envelope/69c0fa44f83ca6a7015f1c8c/embed-link', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(
            array(
                'documentId' => '69bd87a32da418e6c4d2azze',
                'recipientId' => 'rcp_123',
                'returnUrl' => 'https://example.com/signed?session=42',
            ),
            $request->getJsonBody()
        );
        self::assertInstanceOf(EmbedLinkResponse::class, $response);
        self::assertSame('https://sign.pdfgate.com/embed/token', $response->getUrl());
        self::assertSame('2024-02-13T16:06:12+00:00', $response->getExpiresAt()->format(DATE_ATOM));
    }

    public function testCreateEmbedLinkRejectsEmptyEnvelopeId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulEmbedLinkResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Envelope ID cannot be empty.');

        $client->createEmbedLink('   ', array(
            'documentId' => '69bd87a32da418e6c4d2azze',
            'recipientId' => 'rcp_123',
            'returnUrl' => 'https://example.com/signed',
        ));
    }

    public function testChangeEnvelopeRecipientSendsRecipientIdsAndReturnsTypedEnvelopeResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulChangeEnvelopeRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->changeEnvelopeRecipient('69c0fa44f83ca6a7015f1c8c', array(
            'recipientId' => 'rcp_old',
            'documentIds' => array('69bd87a32da418e6c4d2azze'),
            'newRecipientId' => 'rcp_new',
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/envelope/69c0fa44f83ca6a7015f1c8c/change-recipient', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(
            array(
                'recipientId' => 'rcp_old',
                'documentIds' => array('69bd87a32da418e6c4d2azze'),
                'newRecipientId' => 'rcp_new',
            ),
            $request->getJsonBody()
        );
        self::assertInstanceOf(PdfGateEnvelope::class, $response);
        self::assertSame('69c0fa44f83ca6a7015f1c8c', $response->getId());
        self::assertSame(EnvelopeStatus::IN_PROGRESS, $response->getStatus());
        $recipient = $response->getDocuments()[0]->getRecipients()[0];
        self::assertSame('rcp_new', $recipient->getRecipientId());
        self::assertSame('maria@example.com', $recipient->getEmail());
    }

    public function testChangeEnvelopeRecipientLeavesDocumentIdsOutOfBodyWhenNotGiven(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulChangeEnvelopeRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->changeEnvelopeRecipient('69c0fa44f83ca6a7015f1c8c', array(
            'recipientId' => 'rcp_old',
            'newRecipientId' => 'rcp_new',
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/envelope/69c0fa44f83ca6a7015f1c8c/change-recipient', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(
            array(
                'recipientId' => 'rcp_old',
                'newRecipientId' => 'rcp_new',
            ),
            $request->getJsonBody()
        );
    }

    public function testChangeEnvelopeRecipientRejectsEmptyEnvelopeId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulChangeEnvelopeRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Envelope ID cannot be empty.');

        $client->changeEnvelopeRecipient('   ', array(
            'recipientId' => 'rcp_old',
            'newRecipientId' => 'rcp_new',
        ));
    }

    public function testWebhookEventTypeExposesEnvelopeRecipientChanged(): void
    {
        self::assertSame('envelope.recipient.changed', WebhookEventType::ENVELOPE_RECIPIENT_CHANGED);
    }

    public function testGetEnvelopeUsesGetEndpointAndReturnsTypedEnvelopeResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulSendEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->getEnvelope('69c0fa44f83ca6a7015f1c8c');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/envelope/69c0fa44f83ca6a7015f1c8c', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('https://api-sandbox.pdfgate.com/envelope/69c0fa44f83ca6a7015f1c8c', $request->getUrl());
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getJsonBody());
        self::assertNull($request->getMultipartBody());
        self::assertInstanceOf(PdfGateEnvelope::class, $response);
        self::assertSame('69c0fa44f83ca6a7015f1c8c', $response->getId());
        self::assertSame(EnvelopeStatus::IN_PROGRESS, $response->getStatus());
        self::assertCount(1, $response->getDocuments());
        self::assertSame(array('customerId' => 'cus_123', 'department' => 'sales'), $response->getMetadata());
    }

    public function testGetEnvelopeEncodesPathSegment(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulSendEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->getEnvelope('env/id with spaces');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/envelope/env%2Fid%20with%20spaces', parse_url($request->getUrl(), PHP_URL_PATH));
    }

    public function testGetEnvelopeRejectsEmptyEnvelopeId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulSendEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Envelope ID cannot be empty.');

        $client->getEnvelope('   ');
    }

    public function testGetDocumentWrapsTransportFailuresWithRequestContext(): void
    {
        $previous = new RuntimeException('socket failure');
        $transport = new ThrowingTransport($previous);
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        try {
            $client->getDocument('doc_123');
            self::fail('Expected TransportException was not thrown.');
        } catch (TransportException $e) {
            self::assertSame($previous, $e->getPrevious());
            self::assertStringContainsString('GET https://api-sandbox.pdfgate.com/document/doc_123', $e->getMessage());
        }
    }

    public function testGetFileReturnsRewoundReadableStreamAndUsesFilePath(): void
    {
        $binaryBody = $this->successfulPdfBinaryBody();
        $transport = new RecordingTransport(new HttpResponse(200, $binaryBody));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $stream = $client->getFile('doc_123');

        self::assertSame('stream', get_resource_type($stream));
        self::assertSame($binaryBody, stream_get_contents($stream));
        fclose($stream);

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/file/doc_123', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertSame('https://api-sandbox.pdfgate.com/file/doc_123', $request->getUrl());
    }

    public function testGetFileUsesProductionBaseUrlForLiveApiKey(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulPdfBinaryBody()));
        $client = PdfGateClient::createWithTransport('live_key_123', $transport);

        $stream = $client->getFile('doc_live');
        fclose($stream);

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('https://api.pdfgate.com/file/doc_live', $request->getUrl());
    }

    public function testGetFileRejectsEmptyDocumentId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulPdfBinaryBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Document ID cannot be empty.');

        $client->getFile('   ');
    }

    public function testGetFileNon2xxResponsesThrowApiException(): void
    {
        $transport = new RecordingTransport(new HttpResponse(404, 'missing'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        try {
            $client->getFile('missing_doc');
            self::fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            self::assertSame(404, $e->getStatusCode());
            self::assertStringContainsString('missing', $e->getMessage());
        }
    }

    public function testGetFileTransportFailuresAreWrappedWithOriginalCause(): void
    {
        $previous = new RuntimeException('socket failure');
        $transport = new ThrowingTransport($previous);
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        try {
            $client->getFile('doc_123');
            self::fail('Expected TransportException was not thrown.');
        } catch (TransportException $e) {
            self::assertSame($previous, $e->getPrevious());
            self::assertStringContainsString('GET https://api-sandbox.pdfgate.com/file/doc_123', $e->getMessage());
            self::assertStringContainsString('RuntimeException: socket failure', $e->getMessage());
        }
    }

    public function testFlattenPdfForwardsFieldNames(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulFlattenResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->flattenPdf(array(
            'documentId' => 'doc_123',
            'fieldNames' => array('name', 'email'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/forms/flatten', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(array('name', 'email'), $request->getJsonBody()['fieldNames']);
        self::assertSame(true, $request->getJsonBody()['jsonResponse']);
    }

    public function testAddFormFieldsSendsOverridesAndFields(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulAddFormFieldsResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->addFormFields(array(
            'documentId' => 'doc_123',
            'fieldOverrides' => array(
                'full_name' => array('role' => 'signer', 'fontSize' => 12),
            ),
            'fields' => array(
                array(
                    'name' => 'signed_on',
                    'type' => DocumentFieldType::DATE,
                    'page' => 1,
                    'x' => 10,
                    'y' => 20,
                    'width' => 100,
                    'height' => 24,
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/forms/fields', parse_url($request->getUrl(), PHP_URL_PATH));
        $body = $request->getJsonBody();
        self::assertSame('doc_123', $body['documentId']);
        self::assertSame(true, $body['jsonResponse']);
        // Field-override keys are preserved verbatim.
        self::assertArrayHasKey('full_name', $body['fieldOverrides']);
        self::assertSame('signer', $body['fieldOverrides']['full_name']['role']);
        self::assertSame('signed_on', $body['fields'][0]['name']);
        self::assertSame('date', $body['fields'][0]['type']);
        self::assertInstanceOf(PdfGateDocumentMetadata::class, $response);
        self::assertSame('document_fields_added', $response->getType());
    }

    public function testDeleteDocumentSendsDeleteRequest(): void
    {
        $transport = new RecordingTransport(new HttpResponse(204, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->deleteDocument('doc_123');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame('/document/doc_123', parse_url($request->getUrl(), PHP_URL_PATH));
    }

    public function testDeleteDocumentRejectsEmptyId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(204, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $client->deleteDocument('  ');
    }

    public function testCreateWebhookSendsConfigAndParsesResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulWebhookResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->createWebhook(array(
            'url' => 'https://example.com/hook',
            'eventTypes' => array(WebhookEventType::ENVELOPE_COMPLETED, WebhookEventType::ENVELOPE_SENT),
            'description' => 'my hook',
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/webhook', parse_url($request->getUrl(), PHP_URL_PATH));
        $body = $request->getJsonBody();
        self::assertSame('https://example.com/hook', $body['url']);
        self::assertSame(array('envelope.completed', 'envelope.sent'), $body['eventTypes']);
        self::assertSame('my hook', $body['description']);

        self::assertInstanceOf(WebhookResponse::class, $response);
        self::assertSame('wh_123', $response->getId());
        self::assertSame(WebhookStatus::ACTIVE, $response->getStatus());
        self::assertSame(array('envelope.completed'), $response->getEventTypes());
        self::assertSame('whsec_abc', $response->getSecret());
    }

    public function testGetWebhookUsesGetEndpoint(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulWebhookResponseBodyWithoutSecret()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->getWebhook('wh_123');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/webhook/wh_123', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('wh_123', $response->getId());
        self::assertNull($response->getSecret());
    }

    public function testDeleteWebhookSendsDeleteRequest(): void
    {
        $transport = new RecordingTransport(new HttpResponse(204, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->deleteWebhook('wh_123');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame('/webhook/wh_123', parse_url($request->getUrl(), PHP_URL_PATH));
    }

    public function testCreateRecipientSendsPayloadAndParsesResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->createRecipient(array(
            'email' => 'Anna@Example.com',
            'name' => 'Anna Smith',
            'metadata' => array('customerId' => 'cus_123'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/recipient', parse_url($request->getUrl(), PHP_URL_PATH));
        $body = $request->getJsonBody();
        self::assertSame('Anna@Example.com', $body['email']);
        self::assertSame('Anna Smith', $body['name']);
        self::assertSame(array('customerId' => 'cus_123'), $body['metadata']);

        self::assertInstanceOf(PdfGateRecipient::class, $response);
        self::assertSame('rcp_123', $response->getId());
        self::assertSame('anna@example.com', $response->getEmail());
        self::assertSame('Anna Smith', $response->getName());
        self::assertSame(array('customerId' => 'cus_123'), $response->getMetadata());
        self::assertNotNull($response->getCreatedAt());
        self::assertNotNull($response->getUpdatedAt());
        self::assertNull($response->getLastUsedAt());
    }

    public function testListRecipientsSendsEmailQueryAndParsesRecipients(): void
    {
        $body = '{"recipients":[' . $this->successfulRecipientResponseBody() . ',{"id":"rcp_456","email":"anna@example.com"}]}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->listRecipients('Anna@Example.com');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/recipients', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('email=Anna%40Example.com', parse_url($request->getUrl(), PHP_URL_QUERY));

        self::assertCount(2, $response);
        self::assertSame('rcp_123', $response[0]->getId());
        self::assertSame('rcp_456', $response[1]->getId());
        self::assertNull($response[1]->getName());
        self::assertNull($response[1]->getCreatedAt());
    }

    public function testListRecipientsRejectsEmptyEmail(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, '{"recipients":[]}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Email cannot be empty.');

        $client->listRecipients('   ');
    }

    public function testGetRecipientUsesGetEndpoint(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->getRecipient('rcp_123');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/recipient/rcp_123', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('rcp_123', $response->getId());
    }

    public function testGetRecipientRejectsEmptyRecipientId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Recipient ID cannot be empty.');

        $client->getRecipient('   ');
    }

    public function testUpdateRecipientSendsPatchWithBodyAndParsesResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->updateRecipient('rcp_123', array(
            'name' => 'Anna Smith',
            'metadata' => array('customerId' => 'cus_123'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('PATCH', $request->getMethod());
        self::assertSame('/recipient/rcp_123', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(
            array('name' => 'Anna Smith', 'metadata' => array('customerId' => 'cus_123')),
            $request->getJsonBody()
        );
        self::assertInstanceOf(PdfGateRecipient::class, $response);
        self::assertSame('rcp_123', $response->getId());
    }

    public function testUpdateRecipientSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->updateRecipient('rcp_123', array(
            'metadata' => array(),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('{"metadata":{}}', json_encode($request->getJsonBody()));
    }

    public function testUpdateRecipientRejectsEmptyRecipientId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Recipient ID cannot be empty.');

        $client->updateRecipient('', array('name' => 'Anna Smith'));
    }

    public function testDeleteRecipientSendsDeleteRequestWithoutBody(): void
    {
        $transport = new RecordingTransport(new HttpResponse(204, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->deleteRecipient('rcp_123');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame('/recipient/rcp_123', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getJsonBody());
        self::assertNull($request->getMultipartBody());
    }

    public function testDeleteRecipientRejectsEmptyRecipientId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(204, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Recipient ID cannot be empty.');

        $client->deleteRecipient('   ');
    }

    public function testRequestRecipientSignaturePostsWithEmptyBodyAndParsesPendingSignature(): void
    {
        $body = '{"id":"rcp_123","email":"anna@example.com","name":"Anna Smith","createdAt":"2026-01-01T00:00:00.000Z","signature":{"status":"pending","requestedAt":"2026-01-03T00:00:00.000Z","useCount":0}}';
        $transport = new RecordingTransport(new HttpResponse(201, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->requestRecipientSignature('rcp_123');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/recipient/rcp_123/signature/request', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(array(), $request->getJsonBody());

        self::assertInstanceOf(PdfGateRecipient::class, $response);
        self::assertSame('rcp_123', $response->getId());
        $signature = $response->getSignature();
        self::assertNotNull($signature);
        self::assertSame(StoredSignatureStatus::PENDING, $signature->getStatus());
        self::assertNotNull($signature->getRequestedAt());
        self::assertSame('2026-01-03T00:00:00+00:00', $signature->getRequestedAt()->format(DATE_ATOM));
        self::assertSame(0, $signature->getUseCount());
        self::assertNull($signature->getAdoptionMethod());
        self::assertNull($signature->getEnrolledAt());
        self::assertNull($signature->getRevokedAt());
        self::assertNull($signature->getLastUsedAt());
        self::assertNull($signature->getImage());
    }

    public function testRequestRecipientSignatureRejectsEmptyRecipientId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Recipient ID cannot be empty.');

        $client->requestRecipientSignature('');
    }

    public function testGetRecipientParsesActiveStoredSignatureWithImage(): void
    {
        $body = '{"id":"rcp_123","email":"anna@example.com","createdAt":"2026-01-01T00:00:00.000Z","signature":{"status":"active","requestedAt":"2026-01-03T00:00:00.000Z","adoptionMethod":"type_signature","enrolledAt":"2026-01-04T00:00:00.000Z","lastUsedAt":"2026-01-05T00:00:00.000Z","useCount":2,"image":"data:image/png;base64,AAAA"}}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->getRecipient('rcp_123');

        $signature = $response->getSignature();
        self::assertNotNull($signature);
        self::assertSame(StoredSignatureStatus::ACTIVE, $signature->getStatus());
        self::assertSame(SignatureAdoptionMethod::TYPE_SIGNATURE, $signature->getAdoptionMethod());
        self::assertNotNull($signature->getRequestedAt());
        self::assertNotNull($signature->getEnrolledAt());
        self::assertSame('2026-01-04T00:00:00+00:00', $signature->getEnrolledAt()->format(DATE_ATOM));
        self::assertNotNull($signature->getLastUsedAt());
        self::assertSame('2026-01-05T00:00:00+00:00', $signature->getLastUsedAt()->format(DATE_ATOM));
        self::assertNull($signature->getRevokedAt());
        self::assertSame(2, $signature->getUseCount());
        self::assertSame('data:image/png;base64,AAAA', $signature->getImage());
    }

    public function testGetRecipientWithoutSignatureReturnsNullSignature(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->getRecipient('rcp_123');

        self::assertNull($response->getSignature());
    }

    public function testGetRecipientRejectsSignatureThatIsNotAnObject(): void
    {
        $body = '{"id":"rcp_123","email":"anna@example.com","signature":"active"}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Expected "signature" to be an object in recipient response.');

        $client->getRecipient('rcp_123');
    }

    public function testRemoveRecipientSignatureSendsDeleteAndParsesRevokedSignature(): void
    {
        $body = '{"id":"rcp_123","email":"anna@example.com","createdAt":"2026-01-01T00:00:00.000Z","signature":{"status":"revoked","revokedAt":"2026-01-06T00:00:00.000Z","useCount":2}}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $response = $client->removeRecipientSignature('rcp_123');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame('/recipient/rcp_123/signature', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getJsonBody());

        self::assertInstanceOf(PdfGateRecipient::class, $response);
        self::assertSame('rcp_123', $response->getId());
        $signature = $response->getSignature();
        self::assertNotNull($signature);
        self::assertSame(StoredSignatureStatus::REVOKED, $signature->getStatus());
        self::assertNotNull($signature->getRevokedAt());
        self::assertSame('2026-01-06T00:00:00+00:00', $signature->getRevokedAt()->format(DATE_ATOM));
        self::assertSame(2, $signature->getUseCount());
        self::assertNull($signature->getImage());
    }

    public function testRemoveRecipientSignatureRejectsEmptyRecipientId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Recipient ID cannot be empty.');

        $client->removeRecipientSignature('   ');
    }

    public function testCreateEnvelopeForwardsAutoSignAndSendSignedCopyAndParsesThemBack(): void
    {
        $body = '{"id":"env_1","status":"created","createdAt":"2026-01-01T00:00:00.000Z","documents":[{"sourceDocumentId":"doc_1","status":"pending","recipients":[{"recipientId":"rcp_123","email":"ceo@example.com","embedded":false,"autoSign":true,"sendSignedCopy":false,"status":"pending","fields":[]},{"email":"anna@example.com","status":"pending","autoSign":false,"sendSignedCopy":true,"fields":[]}]}]}';
        $transport = new RecordingTransport(new HttpResponse(201, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $envelope = $client->createEnvelope(array(
            'requesterName' => 'HR',
            'documents' => array(
                array(
                    'sourceDocumentId' => 'doc_1',
                    'name' => 'Contract',
                    'recipients' => array(
                        array(
                            'recipientId' => 'rcp_123',
                            'role' => 'ceo',
                            'autoSign' => true,
                            'sendSignedCopy' => false,
                        ),
                        array(
                            'email' => 'anna@example.com',
                            'name' => 'Anna Smith',
                            'role' => 'employee',
                        ),
                    ),
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        $sentRecipients = $request->getJsonBody()['documents'][0]['recipients'];
        self::assertTrue($sentRecipients[0]['autoSign']);
        self::assertFalse($sentRecipients[0]['sendSignedCopy']);
        self::assertArrayNotHasKey('autoSign', $sentRecipients[1]);
        self::assertArrayNotHasKey('sendSignedCopy', $sentRecipients[1]);

        $recipients = $envelope->getDocuments()[0]->getRecipients();
        self::assertTrue($recipients[0]->isAutoSign());
        self::assertFalse($recipients[0]->isSendSignedCopy());
        self::assertFalse($recipients[0]->isEmbedded());
        self::assertFalse($recipients[1]->isAutoSign());
        self::assertTrue($recipients[1]->isSendSignedCopy());
    }

    public function testGetEnvelopeDefaultsAutoSignAndSendSignedCopyToFalseWhenAbsent(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulSendEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $envelope = $client->getEnvelope('69c0fa44f83ca6a7015f1c8c');

        $recipient = $envelope->getDocuments()[0]->getRecipients()[0];
        self::assertFalse($recipient->isAutoSign());
        self::assertFalse($recipient->isSendSignedCopy());
    }

    public function testCreateEnvelopeForwardsBrandingRequestTextAndViewersAndParsesThemBack(): void
    {
        $body = '{"id":"env_1","status":"created","createdAt":"2026-01-01T00:00:00.000Z","brandingId":"brd_123","requestSubject":"Please sign {{documentName}}","requestNote":"Hi {{recipientName}},\nplease sign.","viewers":[{"email":"legal@example.com","name":"Legal Team"},{"email":"audit@example.com","name":"Audit","previewLink":"https://sign.pdfgate.com/preview/token"}],"documents":[{"sourceDocumentId":"doc_1","status":"pending","recipients":[{"email":"anna@example.com","status":"pending","fields":[]},{"email":"mark@example.com","status":"pending","requestSubject":"For you only","requestNote":"Mark, please countersign.","fields":[]}]}]}';
        $transport = new RecordingTransport(new HttpResponse(201, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $envelope = $client->createEnvelope(array(
            'requesterName' => 'John Doe',
            'brandingId' => 'brd_123',
            'requestSubject' => 'Please sign {{documentName}}',
            'requestNote' => "Hi {{recipientName}},\nplease sign.",
            'viewers' => array(
                array('email' => 'legal@example.com', 'name' => 'Legal Team'),
                array('email' => 'audit@example.com', 'name' => 'Audit'),
            ),
            'documents' => array(
                array(
                    'sourceDocumentId' => 'doc_1',
                    'name' => 'Contract',
                    'recipients' => array(
                        array('email' => 'anna@example.com', 'name' => 'Anna Smith'),
                        array(
                            'email' => 'mark@example.com',
                            'name' => 'Mark Jones',
                            'requestSubject' => 'For you only',
                            'requestNote' => 'Mark, please countersign.',
                        ),
                    ),
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('/envelope', parse_url($request->getUrl(), PHP_URL_PATH));
        $sent = $request->getJsonBody();
        self::assertNotNull($sent);
        self::assertSame('brd_123', $sent['brandingId']);
        self::assertSame('Please sign {{documentName}}', $sent['requestSubject']);
        self::assertSame("Hi {{recipientName}},\nplease sign.", $sent['requestNote']);
        self::assertSame(
            array(
                array('email' => 'legal@example.com', 'name' => 'Legal Team'),
                array('email' => 'audit@example.com', 'name' => 'Audit'),
            ),
            $sent['viewers']
        );
        $sentRecipients = $sent['documents'][0]['recipients'];
        self::assertArrayNotHasKey('requestSubject', $sentRecipients[0]);
        self::assertArrayNotHasKey('requestNote', $sentRecipients[0]);
        self::assertSame('For you only', $sentRecipients[1]['requestSubject']);
        self::assertSame('Mark, please countersign.', $sentRecipients[1]['requestNote']);

        self::assertSame('brd_123', $envelope->getBrandingId());
        self::assertSame('Please sign {{documentName}}', $envelope->getRequestSubject());
        self::assertSame("Hi {{recipientName}},\nplease sign.", $envelope->getRequestNote());
        $viewers = $envelope->getViewers();
        self::assertCount(2, $viewers);
        self::assertSame('legal@example.com', $viewers[0]->getEmail());
        self::assertSame('Legal Team', $viewers[0]->getName());
        self::assertNull($viewers[0]->getPreviewLink());
        self::assertSame('https://sign.pdfgate.com/preview/token', $viewers[1]->getPreviewLink());
        $recipients = $envelope->getDocuments()[0]->getRecipients();
        self::assertNull($recipients[0]->getRequestSubject());
        self::assertNull($recipients[0]->getRequestNote());
        self::assertSame('For you only', $recipients[1]->getRequestSubject());
        self::assertSame('Mark, please countersign.', $recipients[1]->getRequestNote());
    }

    public function testCreateEnvelopeSendsNullBrandingIdAsJsonNull(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulCreateEnvelopeResponseBodyWithoutMetadata()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createEnvelope(array(
            'requesterName' => 'John Doe',
            'brandingId' => null,
            'documents' => array(
                array(
                    'sourceDocumentId' => 'doc_1',
                    'name' => 'Contract',
                    'recipients' => array(
                        array('email' => 'anna@example.com', 'name' => 'Anna Smith'),
                    ),
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        $sent = $request->getJsonBody();
        self::assertNotNull($sent);
        self::assertArrayHasKey('brandingId', $sent);
        self::assertNull($sent['brandingId']);
        self::assertStringContainsString('"brandingId":null', (string) json_encode($sent));
    }

    public function testCreateEnvelopeLeavesBrandingIdOutWhenNotGiven(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulCreateEnvelopeResponseBodyWithoutMetadata()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $envelope = $client->createEnvelope(array(
            'requesterName' => 'John Doe',
            'documents' => array(
                array(
                    'sourceDocumentId' => 'doc_1',
                    'name' => 'Contract',
                    'recipients' => array(
                        array('email' => 'anna@example.com', 'name' => 'Anna Smith'),
                    ),
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        $sent = $request->getJsonBody();
        self::assertNotNull($sent);
        self::assertArrayNotHasKey('brandingId', $sent);
        self::assertArrayNotHasKey('requestSubject', $sent);
        self::assertArrayNotHasKey('requestNote', $sent);
        self::assertArrayNotHasKey('viewers', $sent);

        self::assertNull($envelope->getBrandingId());
        self::assertNull($envelope->getRequestSubject());
        self::assertNull($envelope->getRequestNote());
        self::assertSame(array(), $envelope->getViewers());
    }

    public function testGetEnvelopeRejectsViewersThatAreNotAnArray(): void
    {
        $body = '{"id":"env_1","status":"created","createdAt":"2026-01-01T00:00:00.000Z","viewers":"legal@example.com","documents":[]}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Expected "viewers" to be an array in envelope response.');

        $client->getEnvelope('env_1');
    }

    public function testCreateBrandingSendsMultipartPartsAndParsesResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulBrandingResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);
        $logo = new \CURLFile(__FILE__, 'image/png', 'logo.png');

        $branding = $client->createBranding(array(
            'name' => 'Acme Corp',
            'logo' => $logo,
            'primaryColor' => '#0055d4',
            'isDefault' => true,
            'metadata' => array('brand' => 'acme', 'tier' => 2),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api-sandbox.pdfgate.com/branding', $request->getUrl());
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getJsonBody());
        self::assertSame(
            array(
                'name' => 'Acme Corp',
                'logo' => $logo,
                'primaryColor' => '#0055d4',
                'isDefault' => true,
                'metadata' => '{"brand":"acme","tier":2}',
            ),
            $request->getMultipartBody()
        );

        self::assertInstanceOf(PdfGateBranding::class, $branding);
        self::assertSame('brd_123', $branding->getId());
        self::assertSame('Acme Corp', $branding->getName());
        self::assertTrue($branding->isDefault());
        self::assertSame('https://api.pdfgate.com/branding/logo/abc.png', $branding->getLogoUrl());
        self::assertSame(240, $branding->getLogoWidth());
        self::assertSame(60, $branding->getLogoHeight());
        self::assertSame('#0055d4', $branding->getPrimaryColor());
        self::assertSame(array('brand' => 'acme'), $branding->getMetadata());
        self::assertSame('2026-12-24T10:00:00+00:00', $branding->getCreatedAt()->format(DATE_ATOM));
        self::assertNotNull($branding->getUpdatedAt());
        self::assertSame('2026-12-25T10:00:00+00:00', $branding->getUpdatedAt()->format(DATE_ATOM));
    }

    public function testCreateBrandingLeavesOptionalPartsOutAndAcceptsJpgLogo(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulBrandingResponseBodyWithoutOptionalFields()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);
        $logo = new \CURLFile(__FILE__, 'image/jpeg', 'logo.jpg');

        $branding = $client->createBranding(array(
            'name' => 'Acme Corp',
            'logo' => $logo,
            'metadata' => array(),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            array('name' => 'Acme Corp', 'logo' => $logo, 'metadata' => '{}'),
            $request->getMultipartBody()
        );
        self::assertSame('image/jpeg', $logo->getMimeType());

        self::assertFalse($branding->isDefault());
        self::assertNull($branding->getPrimaryColor());
        self::assertNull($branding->getMetadata());
        self::assertNull($branding->getUpdatedAt());
    }

    public function testCreateBrandingRejectsResponseWithoutLogoUrl(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, '{"id":"brd_123","name":"Acme Corp","isDefault":false,"logoWidth":240,"logoHeight":60,"createdAt":"2026-12-24T10:00:00.000Z"}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Missing "logoUrl" in branding response.');

        $client->createBranding(array(
            'name' => 'Acme Corp',
            'logo' => new \CURLFile(__FILE__, 'image/png', 'logo.png'),
        ));
    }

    public function testListBrandingsUsesGetEndpointAndParsesBrandings(): void
    {
        $body = '{"brandings":[' . $this->successfulBrandingResponseBody() . ',' . $this->successfulBrandingResponseBodyWithoutOptionalFields() . ']}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $brandings = $client->listBrandings();

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://api-sandbox.pdfgate.com/brandings', $request->getUrl());
        self::assertNull($request->getJsonBody());
        self::assertNull($request->getMultipartBody());

        self::assertCount(2, $brandings);
        self::assertSame('brd_123', $brandings[0]->getId());
        self::assertSame('brd_456', $brandings[1]->getId());
        self::assertFalse($brandings[1]->isDefault());
    }

    public function testListBrandingsRejectsResponseWithoutBrandingsArray(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, '{"items":[]}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Expected "brandings" to be an array in list brandings response.');

        $client->listBrandings();
    }

    public function testGetBrandingUsesGetEndpointAndEncodesPathSegment(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulBrandingResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $branding = $client->getBranding('brd/123');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/branding/brd%2F123', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('brd_123', $branding->getId());
    }

    public function testGetBrandingRejectsEmptyBrandingId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulBrandingResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Branding ID cannot be empty.');

        $client->getBranding('  ');
    }

    public function testUpdateBrandingSendsJsonPatchWithOnlyTheGivenFields(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulBrandingResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $branding = $client->updateBranding('brd_123', array(
            'name' => 'Acme',
            'isDefault' => false,
            'metadata' => array('brand' => 'acme'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('PATCH', $request->getMethod());
        self::assertSame('/branding/brd_123', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertNull($request->getMultipartBody());
        self::assertSame(
            array('name' => 'Acme', 'isDefault' => false, 'metadata' => array('brand' => 'acme')),
            $request->getJsonBody()
        );
        self::assertInstanceOf(PdfGateBranding::class, $branding);
    }

    public function testUpdateBrandingSendsNullPrimaryColorAsJsonNull(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulBrandingResponseBodyWithoutOptionalFields()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $branding = $client->updateBranding('brd_456', array(
            'primaryColor' => null,
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertNull($request->getMultipartBody());
        $sent = $request->getJsonBody();
        self::assertNotNull($sent);
        self::assertSame(array('primaryColor' => null), $sent);
        self::assertSame('{"primaryColor":null}', json_encode($sent));
        self::assertNull($branding->getPrimaryColor());
    }

    public function testUpdateBrandingSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulBrandingResponseBodyWithoutOptionalFields()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->updateBranding('brd_456', array(
            'metadata' => array(),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertNull($request->getMultipartBody());
        self::assertSame('{"metadata":{}}', json_encode($request->getJsonBody()));
    }

    public function testUpdateBrandingWithLogoSendsMultipartPatchAndEmptyColourForNull(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulBrandingResponseBodyWithoutOptionalFields()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);
        $logo = new \CURLFile(__FILE__, 'image/png', 'new-logo.png');

        $client->updateBranding('brd_456', array(
            'logo' => $logo,
            'name' => 'Acme',
            'primaryColor' => null,
            'metadata' => array('brand' => 'acme'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('PATCH', $request->getMethod());
        self::assertSame('/branding/brd_456', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertNull($request->getJsonBody());
        self::assertSame(
            array(
                'logo' => $logo,
                'name' => 'Acme',
                'primaryColor' => '',
                'metadata' => '{"brand":"acme"}',
            ),
            $request->getMultipartBody()
        );
    }

    public function testUpdateBrandingWithLogoLeavesColourOutWhenNotGiven(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulBrandingResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);
        $logo = new \CURLFile(__FILE__, 'image/png', 'new-logo.png');

        $client->updateBranding('brd_123', array('logo' => $logo));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(array('logo' => $logo), $request->getMultipartBody());
    }

    public function testUpdateBrandingRejectsEmptyBrandingId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulBrandingResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Branding ID cannot be empty.');

        $client->updateBranding('', array('name' => 'Acme'));
    }

    public function testDeleteBrandingSendsDeleteRequestWithoutBody(): void
    {
        $transport = new RecordingTransport(new HttpResponse(204, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->deleteBranding('brd_123');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame('/branding/brd_123', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getJsonBody());
        self::assertNull($request->getMultipartBody());
    }

    public function testDeleteBrandingRejectsEmptyBrandingId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(204, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Branding ID cannot be empty.');

        $client->deleteBranding('');
    }

    private function successfulBrandingResponseBody(): string
    {
        return '{"id":"brd_123","name":"Acme Corp","isDefault":true,"logoUrl":"https://api.pdfgate.com/branding/logo/abc.png","logoWidth":240,"logoHeight":60,"primaryColor":"#0055d4","metadata":{"brand":"acme"},"createdAt":"2026-12-24T10:00:00.000Z","updatedAt":"2026-12-25T10:00:00.000Z"}';
    }

    private function successfulBrandingResponseBodyWithoutOptionalFields(): string
    {
        return '{"id":"brd_456","name":"Acme Corp","isDefault":false,"logoUrl":"https://api.pdfgate.com/branding/logo/def.jpg","logoWidth":120,"logoHeight":120,"createdAt":"2026-12-24T10:00:00.000Z"}';
    }

    private function successfulAddFormFieldsResponseBody(): string
    {
        return '{"id":"6642381c5c61","status":"completed","type":"document_fields_added","fileUrl":"https://api.pdfgate.com/file/open/token","size":1620006,"createdAt":"2024-02-13T15:56:12.607Z","derivedFrom":"doc_123"}';
    }

    private function successfulWebhookResponseBody(): string
    {
        return '{"id":"wh_123","url":"https://example.com/hook","eventTypes":["envelope.completed"],"status":"active","secret":"whsec_abc","createdAt":"2024-02-13T15:56:12.607Z"}';
    }

    private function successfulWebhookResponseBodyWithoutSecret(): string
    {
        return '{"id":"wh_123","url":"https://example.com/hook","eventTypes":["envelope.sent"],"status":"active","createdAt":"2024-02-13T15:56:12.607Z"}';
    }

    private function successfulGenerateResponseBody(): string
    {
        return '{"id":"6642381c5c61","status":"completed","type":"from_html","fileUrl":"https://api.pdfgate.com/file/open/token","size":1620006,"createdAt":"2024-02-13T15:56:12.607Z"}';
    }

    private function successfulGenerateResponseWithoutFileUrlBody(): string
    {
        return '{"id":"6642381c5c61","status":"completed","type":"from_html","size":1620006,"createdAt":"2024-02-13T15:56:12.607Z"}';
    }

    private function successfulFlattenResponseBody(): string
    {
        return '{"id":"6642381c5c61","status":"completed","type":"flattened","fileUrl":"https://api.pdfgate.com/file/open/token","size":1620006,"createdAt":"2024-02-13T15:56:12.607Z","derivedFrom":"68f920bacfe16de217f019as"}';
    }

    private function successfulUploadResponseBody(): string
    {
        return '{"id":"6642381c5c61","status":"completed","type":"uploaded","fileUrl":"https://api.pdfgate.com/file/open/token","size":1620006,"createdAt":"2024-02-13T15:56:12.607Z","derivedFrom":"68f920bacfe16de217f019as"}';
    }

    private function successfulWatermarkResponseBody(): string
    {
        return '{"id":"6642381c5c61","status":"completed","type":"watermarked","fileUrl":"https://api.pdfgate.com/file/open/token","size":1620006,"createdAt":"2024-02-13T15:56:12.607Z","derivedFrom":"68f920bacfe16de217f019as"}';
    }

    private function successfulGetDocumentResponseWithoutTypeBody(): string
    {
        return '{"id":"6642381c5c61","status":"completed","fileUrl":"https://api.pdfgate.com/file/open/token","size":1620006,"createdAt":"2024-02-13T15:56:12.607Z"}';
    }

    private function successfulCreateEnvelopeResponseBody(): string
    {
        return '{"id":"69c0fa44f83ca6a7015f1c8c","status":"created","documents":[{"sourceDocumentId":"69bd87a32da418e6c4d2azze","recipients":[{"email":"anna@example.com","status":"pending","fields":[{"name":"signature","type":"signature"}]}],"status":"pending"}],"createdAt":"2024-02-13T15:56:12.607Z","metadata":{"customerId":"cus_123","department":"sales"}}';
    }

    private function successfulCreateEnvelopeResponseBodyWithoutMetadata(): string
    {
        return '{"id":"69c0fa44f83ca6a7015f1c8c","status":"created","documents":[{"sourceDocumentId":"69bd87a32da418e6c4d2azze","recipients":[{"email":"anna@example.com","status":"pending","fields":[]}],"status":"pending"}],"createdAt":"2024-02-13T15:56:12.607Z"}';
    }

    private function successfulEmbedLinkResponseBody(): string
    {
        return '{"url":"https://sign.pdfgate.com/embed/token","expiresAt":"2024-02-13T16:06:12.607Z"}';
    }

    private function successfulChangeEnvelopeRecipientResponseBody(): string
    {
        return '{"id":"69c0fa44f83ca6a7015f1c8c","status":"in_progress","documents":[{"sourceDocumentId":"69bd87a32da418e6c4d2azze","recipients":[{"recipientId":"rcp_new","email":"maria@example.com","role":"signer","status":"pending","fields":[]}],"status":"pending"}],"createdAt":"2024-02-13T15:56:12.607Z"}';
    }

    private function successfulRecipientResponseBody(): string
    {
        return '{"id":"rcp_123","email":"anna@example.com","name":"Anna Smith","metadata":{"customerId":"cus_123"},"createdAt":"2024-02-13T15:56:12.607Z","updatedAt":"2024-02-13T15:56:12.607Z"}';
    }

    private function successfulSendEnvelopeResponseBody(): string
    {
        return '{"id":"69c0fa44f83ca6a7015f1c8c","status":"in_progress","documents":[{"sourceDocumentId":"69bd87a32da418e6c4d2azze","recipients":[{"email":"anna@example.com","status":"pending","fields":[]}],"status":"pending"}],"createdAt":"2024-02-13T15:56:12.607Z","metadata":{"customerId":"cus_123","department":"sales"}}';
    }

    private function successfulPdfBinaryBody(): string
    {
        return "%PDF-1.7\n1 0 obj\n<< /Type /Catalog >>\nendobj\n";
    }
}

final class RecordingTransport implements HttpTransportInterface
{
    /** @var HttpResponse */
    private $response;

    /** @var HttpRequest|null */
    public $lastRequest;

    public function __construct(HttpResponse $response)
    {
        $this->response = $response;
        $this->lastRequest = null;
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->lastRequest = $request;

        return $this->response;
    }
}

final class ThrowingTransport implements HttpTransportInterface
{
    /** @var RuntimeException */
    private $exception;

    public function __construct(RuntimeException $exception)
    {
        $this->exception = $exception;
    }

    public function send(HttpRequest $request): HttpResponse
    {
        throw $this->exception;
    }
}
