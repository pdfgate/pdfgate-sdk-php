<?php

declare(strict_types=1);

namespace PdfGate\Tests\Unit;

use PdfGate\Dto\EmbedLinkResponse;
use PdfGate\Dto\EnvelopeTemplateResponse;
use PdfGate\Dto\ListBrandingsResponse;
use PdfGate\Dto\ListDocumentsResponse;
use PdfGate\Dto\ListEnvelopesResponse;
use PdfGate\Dto\ListRecipientsResponse;
use PdfGate\Dto\ListSigningTemplatesResponse;
use PdfGate\Dto\ListWebhooksResponse;
use PdfGate\Dto\PdfGateBranding;
use PdfGate\Dto\PdfGateEnvelope;
use PdfGate\Dto\PdfGateDocumentMetadata;
use PdfGate\Dto\PdfGateRecipient;
use PdfGate\Dto\PdfGateSigningTemplate;
use PdfGate\Dto\WebhookResponse;
use PdfGate\Enum\DocumentFieldType;
use PdfGate\Enum\DocumentRecipientStatus;
use PdfGate\Enum\EnvelopeDocumentStatus;
use PdfGate\Enum\EnvelopeSource;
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

    public function testGeneratePdfSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulGenerateResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->generatePdf(array('html' => '<p>Hello</p>', 'metadata' => array()));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            '{"html":"<p>Hello<\/p>","metadata":{},"jsonResponse":true}',
            json_encode($request->getJsonBody())
        );
    }

    public function testUploadFileWithUrlSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulUploadResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->uploadFile(array('url' => 'https://example.com/input.pdf', 'metadata' => array()));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            '{"url":"https:\/\/example.com\/input.pdf","metadata":{}}',
            json_encode($request->getJsonBody())
        );
    }

    public function testFlattenPdfSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulFlattenResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->flattenPdf(array('documentId' => 'doc_123', 'metadata' => array()));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            '{"documentId":"doc_123","metadata":{},"jsonResponse":true}',
            json_encode($request->getJsonBody())
        );
    }

    public function testAddFormFieldsSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulAddFormFieldsResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->addFormFields(array('documentId' => 'doc_123', 'metadata' => array()));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            '{"documentId":"doc_123","metadata":{},"jsonResponse":true}',
            json_encode($request->getJsonBody())
        );
    }

    public function testCompressPdfSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulFlattenResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->compressPdf(array('documentId' => 'doc_123', 'metadata' => array()));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            '{"documentId":"doc_123","metadata":{},"jsonResponse":true}',
            json_encode($request->getJsonBody())
        );
    }

    public function testProtectPdfSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulFlattenResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->protectPdf(array('documentId' => 'doc_123', 'userPassword' => 'user-pass', 'metadata' => array()));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            '{"documentId":"doc_123","userPassword":"user-pass","metadata":{},"jsonResponse":true}',
            json_encode($request->getJsonBody())
        );
    }

    public function testCreateEnvelopeSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulCreateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createEnvelope(array(
            'requesterName' => 'John Doe',
            'documents' => array(
                array(
                    'sourceDocumentId' => 'doc_123',
                    'name' => 'Contract',
                    'recipients' => array(
                        array('email' => 'anna@example.com', 'name' => 'Anna Smith'),
                    ),
                ),
            ),
            'metadata' => array(),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertStringEndsWith(',"metadata":{}}', (string) json_encode($request->getJsonBody()));
    }

    public function testCreateRecipientSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulRecipientResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createRecipient(array(
            'email' => 'anna@example.com',
            'name' => 'Anna Smith',
            'metadata' => array(),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            '{"email":"anna@example.com","name":"Anna Smith","metadata":{}}',
            json_encode($request->getJsonBody())
        );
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

    public function testCreateSigningTemplatePostsNameDocumentsAndMetadataAndParsesResponse(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSigningTemplateResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $template = $client->createSigningTemplate(array(
            'name' => 'Employment contract',
            'documents' => array(
                array('sourceDocumentId' => 'doc_123', 'name' => 'Contract'),
            ),
            'metadata' => array('department' => 'hr'),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api-sandbox.pdfgate.com/signing-template', $request->getUrl());
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getMultipartBody());
        self::assertSame(
            array(
                'name' => 'Employment contract',
                'documents' => array(
                    array('sourceDocumentId' => 'doc_123', 'name' => 'Contract'),
                ),
                'metadata' => array('department' => 'hr'),
            ),
            $request->getJsonBody()
        );

        self::assertInstanceOf(PdfGateSigningTemplate::class, $template);
        self::assertSame('tpl_123', $template->getId());
        self::assertSame('Employment contract', $template->getName());
        self::assertSame(2, $template->getVersion());
        self::assertSame(array('department' => 'hr'), $template->getMetadata());
        self::assertSame('2026-01-01T00:00:00+00:00', $template->getCreatedAt()->format(DATE_ATOM));
        self::assertNotNull($template->getUpdatedAt());
        self::assertSame('2026-01-02T00:00:00+00:00', $template->getUpdatedAt()->format(DATE_ATOM));

        $documents = $template->getDocuments();
        self::assertCount(1, $documents);
        self::assertSame('tdoc_123', $documents[0]->getDocumentId());
        self::assertSame('Contract', $documents[0]->getName());
        $roles = $documents[0]->getRoles();
        self::assertCount(2, $roles);
        self::assertSame('employee', $roles[0]->getName());
        self::assertSame('manager', $roles[1]->getName());

        $employeeFields = $roles[0]->getFields();
        self::assertCount(4, $employeeFields);
        self::assertSame('employee_name', $employeeFields[0]->getName());
        self::assertSame(DocumentFieldType::TEXT, $employeeFields[0]->getType());
        self::assertTrue($employeeFields[0]->isRequired());
        self::assertSame(1, $employeeFields[0]->getPage());
        self::assertFalse($employeeFields[0]->isDisabled());
        self::assertSame('Your full name', $employeeFields[0]->getDescription());
        self::assertSame(80, $employeeFields[0]->getMaxLength());
        self::assertSame('Anna', $employeeFields[0]->getValue());
        self::assertSame(array(), $employeeFields[0]->getOptions());

        self::assertSame(DocumentFieldType::DATETIME, $employeeFields[1]->getType());
        self::assertSame('dd/mm/yyyy', $employeeFields[1]->getFormat());
        self::assertTrue($employeeFields[1]->isAutoFill());

        self::assertSame(DocumentFieldType::SELECT, $employeeFields[2]->getType());
        self::assertFalse($employeeFields[2]->isRequired());
        $selectOptions = $employeeFields[2]->getOptions();
        self::assertCount(2, $selectOptions);
        self::assertSame('Full time', $selectOptions[0]->getLabel());
        self::assertSame('full', $selectOptions[0]->getValue());
        self::assertSame('Part time', $selectOptions[1]->getLabel());
        self::assertNull($selectOptions[1]->getValue());

        self::assertSame(DocumentFieldType::RADIO_BUTTON, $employeeFields[3]->getType());
        $radioOptions = $employeeFields[3]->getOptions();
        self::assertSame('Yes', $radioOptions[0]->getLabel());
        self::assertSame('yes', $radioOptions[0]->getValue());

        $managerFields = $roles[1]->getFields();
        self::assertCount(2, $managerFields);
        self::assertSame('manager_signature', $managerFields[0]->getName());
        self::assertSame(DocumentFieldType::SIGNATURE, $managerFields[0]->getType());
        self::assertSame(2, $managerFields[0]->getPage());
        self::assertNull($managerFields[0]->getDescription());
        self::assertNull($managerFields[0]->getFormat());
        self::assertNull($managerFields[0]->getMaxLength());
        self::assertNull($managerFields[0]->isDisabled());
        self::assertNull($managerFields[0]->isAutoFill());
        self::assertNull($managerFields[0]->isChecked());
        self::assertNull($managerFields[0]->getValue());
        self::assertSame(DocumentFieldType::CHECKBOX, $managerFields[1]->getType());
        self::assertTrue($managerFields[1]->isChecked());
        self::assertNull($managerFields[1]->getPage());
    }

    public function testCreateSigningTemplateLeavesMetadataOutAndParsesResponseWithoutVersionAndUpdatedAt(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSigningTemplateResponseBodyWithoutOptionalFields()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $template = $client->createSigningTemplate(array(
            'name' => 'Employment contract',
            'documents' => array(
                array('sourceDocumentId' => 'doc_123', 'name' => 'Contract'),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        $sent = $request->getJsonBody();
        self::assertNotNull($sent);
        self::assertArrayNotHasKey('metadata', $sent);

        self::assertSame('tpl_456', $template->getId());
        self::assertNull($template->getVersion());
        self::assertNull($template->getMetadata());
        self::assertNull($template->getUpdatedAt());
        self::assertSame('2026-01-01T00:00:00+00:00', $template->getCreatedAt()->format(DATE_ATOM));
        self::assertSame('Recipient 1', $template->getDocuments()[0]->getRoles()[0]->getName());
        self::assertSame(array(), $template->getDocuments()[0]->getRoles()[0]->getFields());
    }

    public function testCreateSigningTemplateRejectsResponseWithoutDocuments(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, '{"id":"tpl_123","name":"Employment contract","createdAt":"2026-01-01T00:00:00.000Z"}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Missing "documents" in signing template response.');

        $client->createSigningTemplate(array(
            'name' => 'Employment contract',
            'documents' => array(
                array('sourceDocumentId' => 'doc_123', 'name' => 'Contract'),
            ),
        ));
    }

    public function testCreateSigningTemplateRejectsRolesThatAreNotAnArray(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, '{"id":"tpl_123","name":"Employment contract","documents":[{"documentId":"tdoc_123","name":"Contract","roles":"employee"}],"createdAt":"2026-01-01T00:00:00.000Z"}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Expected "roles" to be an array in signing template document response.');

        $client->createSigningTemplate(array(
            'name' => 'Employment contract',
            'documents' => array(
                array('sourceDocumentId' => 'doc_123', 'name' => 'Contract'),
            ),
        ));
    }

    public function testListMethodsSendNoQueryStringWithoutParametersAndReadHasMore(): void
    {
        foreach ($this->listMethods() as $method => $list) {
            $transport = new RecordingTransport(new HttpResponse(200, '{"' . $list['key'] . '":[],"hasMore":false}'));
            $client = PdfGateClient::createWithTransport('test_key_123', $transport);

            $page = $this->callList($client, $method, array());

            $request = $transport->lastRequest;
            self::assertNotNull($request);
            self::assertSame('GET', $request->getMethod(), $method);
            self::assertSame('https://api-sandbox.pdfgate.com' . $list['path'], $request->getUrl(), $method);
            self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
            self::assertNull($request->getJsonBody());
            self::assertNull($request->getMultipartBody());
            self::assertSame(array(), $page['records'], $method);
            self::assertFalse($page['hasMore'], $method);
        }
    }

    public function testListMethodsSendTheSharedParameters(): void
    {
        foreach ($this->listMethods() as $method => $list) {
            $transport = new RecordingTransport(new HttpResponse(200, '{"' . $list['key'] . '":[],"hasMore":true}'));
            $client = PdfGateClient::createWithTransport('test_key_123', $transport);

            $page = $this->callList($client, $method, array(
                'limit' => 25,
                'startingAfter' => '6b34e0c305be1e3d59c8f352',
                'createdAfter' => new \DateTimeImmutable('2026-12-01T12:00:00+02:00'),
                'createdBefore' => '2027-01-01',
            ));

            $request = $transport->lastRequest;
            self::assertNotNull($request);
            self::assertSame(
                'https://api-sandbox.pdfgate.com' . $list['path']
                    . '?limit=25&startingAfter=6b34e0c305be1e3d59c8f352'
                    . '&createdAfter=2026-12-01T10%3A00%3A00.000Z&createdBefore=2027-01-01',
                $request->getUrl(),
                $method
            );
            self::assertTrue($page['hasMore'], $method);
        }
    }

    public function testListMethodsLeaveOutNullParametersAndEmptyLists(): void
    {
        foreach ($this->listMethods() as $method => $list) {
            $transport = new RecordingTransport(new HttpResponse(200, '{"' . $list['key'] . '":[],"hasMore":false}'));
            $client = PdfGateClient::createWithTransport('test_key_123', $transport);

            $this->callList($client, $method, array(
                'limit' => null,
                'startingAfter' => null,
                'createdAfter' => null,
                'status' => array(),
                'metadata' => array(),
            ));

            $request = $transport->lastRequest;
            self::assertNotNull($request);
            self::assertSame('https://api-sandbox.pdfgate.com' . $list['path'], $request->getUrl(), $method);
        }
    }

    public function testListMethodsSendMetadataStringsNumbersAndBooleansWithTheKeysAsWritten(): void
    {
        foreach ($this->listMethods() as $method => $list) {
            if ($method === 'listWebhooks') {
                // Webhooks have no metadata.
                continue;
            }

            $transport = new RecordingTransport(new HttpResponse(200, '{"' . $list['key'] . '":[],"hasMore":false}'));
            $client = PdfGateClient::createWithTransport('test_key_123', $transport);

            $this->callList($client, $method, array(
                'metadata' => array(
                    'customerId' => 'cus 123',
                    'order_number' => 42,
                    'ratio' => 1.5,
                    'Is-VIP' => true,
                    'archived' => false,
                    'skipped' => null,
                ),
            ));

            $request = $transport->lastRequest;
            self::assertNotNull($request);
            self::assertSame(
                'metadata%5BcustomerId%5D=cus%20123&metadata%5Border_number%5D=42&metadata%5Bratio%5D=1.5'
                    . '&metadata%5BIs-VIP%5D=true&metadata%5Barchived%5D=false',
                parse_url($request->getUrl(), PHP_URL_QUERY),
                $method
            );
        }
    }

    public function testListDatesAreSentInUtcFromNativeValuesAndAsGivenFromStrings(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, '{"documents":[],"hasMore":false}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->listDocuments(array(
            'createdAfter' => new \DateTime('2026-12-01 00:30:00.250', new \DateTimeZone('Europe/Athens')),
            'createdBefore' => new \DateTimeImmutable('2026-12-31T23:59:59Z'),
            'expiresAfter' => '2026-12-01',
            'expiresBefore' => '2026-12-01T10:00:00+02:00',
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            'createdAfter=2026-11-30T22%3A30%3A00.250Z&createdBefore=2026-12-31T23%3A59%3A59.000Z'
                . '&expiresAfter=2026-12-01&expiresBefore=2026-12-01T10%3A00%3A00%2B02%3A00',
            parse_url($request->getUrl(), PHP_URL_QUERY)
        );
    }

    public function testListRejectsAParameterValueThatCannotBeSent(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, '{"documents":[],"hasMore":false}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A list parameter must be a string, a number, a boolean, a date or an array of them.');

        $this->callList($client, 'listDocuments', array('derivedFrom' => new \stdClass()));
    }

    public function testListMethodsRejectAResponseWithoutTheRecordsArray(): void
    {
        $messages = array(
            'listDocuments' => 'Expected "documents" to be an array in list documents response.',
            'listEnvelopes' => 'Expected "envelopes" to be an array in list envelopes response.',
            'listWebhooks' => 'Expected "webhooks" to be an array in list webhooks response.',
            'listRecipients' => 'Expected "recipients" to be an array in list recipients response.',
            'listSigningTemplates' => 'Expected "signingTemplates" to be an array in list signing templates response.',
            'listBrandings' => 'Expected "brandings" to be an array in list brandings response.',
        );

        foreach ($messages as $method => $message) {
            $transport = new RecordingTransport(new HttpResponse(200, '{"items":[],"hasMore":false}'));
            $client = PdfGateClient::createWithTransport('test_key_123', $transport);

            try {
                $this->callList($client, $method, array());
                self::fail($method . ' accepted a response without its records.');
            } catch (TransportException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testListMethodsRejectAResponseWithoutHasMore(): void
    {
        $messages = array(
            'listDocuments' => 'Missing "hasMore" in list documents response.',
            'listEnvelopes' => 'Missing "hasMore" in list envelopes response.',
            'listWebhooks' => 'Missing "hasMore" in list webhooks response.',
            'listRecipients' => 'Missing "hasMore" in list recipients response.',
            'listSigningTemplates' => 'Missing "hasMore" in list signing templates response.',
            'listBrandings' => 'Missing "hasMore" in list brandings response.',
        );

        foreach ($messages as $method => $message) {
            $key = $this->listMethods()[$method]['key'];
            $transport = new RecordingTransport(new HttpResponse(200, '{"' . $key . '":[]}'));
            $client = PdfGateClient::createWithTransport('test_key_123', $transport);

            try {
                $this->callList($client, $method, array());
                self::fail($method . ' accepted a response without hasMore.');
            } catch (TransportException $exception) {
                self::assertSame($message, $exception->getMessage());
            }
        }
    }

    public function testListMethodsPassOnTheRefusalOfTheApi(): void
    {
        $transport = new RecordingTransport(new HttpResponse(400, '{"statusCode":400,"message":"startingAfter must be a valid id"}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        try {
            $client->listEnvelopes(array('startingAfter' => 'abc'));
            self::fail('Expected ApiException was not thrown.');
        } catch (ApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
            self::assertStringContainsString('startingAfter', $exception->getResponseBody());
        }
    }

    public function testListDocumentsSendsItsFiltersAndParsesDocumentsWithoutAFileUrl(): void
    {
        $body = '{"documents":[{"id":"doc_2","status":"completed","type":"flattened","size":2048,"createdAt":"2026-12-02T10:00:00.000Z","expiresAt":"2027-01-01T10:00:00.000Z","derivedFrom":"doc_1","metadata":{"orderId":"ord_1"}},{"id":"doc_1","status":"completed","type":"from_html","size":1024,"createdAt":"2026-12-01T10:00:00.000Z"}],"hasMore":true}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $list = $client->listDocuments(array(
            'type' => array('from_html', 'flattened'),
            'status' => array('completed', 'processing'),
            'derivedFrom' => 'doc_1',
            'envelopeId' => 'env_1',
            'metadata' => array('orderId' => 'ord_1'),
            'expiresAfter' => new \DateTimeImmutable('2026-12-10T00:00:00Z'),
            'expiresBefore' => '2027-01-10',
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/documents', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(
            'type=from_html%2Cflattened&status=completed%2Cprocessing&derivedFrom=doc_1&envelopeId=env_1'
                . '&metadata%5BorderId%5D=ord_1&expiresAfter=2026-12-10T00%3A00%3A00.000Z&expiresBefore=2027-01-10',
            parse_url($request->getUrl(), PHP_URL_QUERY)
        );

        self::assertInstanceOf(ListDocumentsResponse::class, $list);
        self::assertTrue($list->hasMore());
        $documents = $list->getDocuments();
        self::assertCount(2, $documents);
        self::assertSame('doc_2', $documents[0]->getId());
        self::assertSame('flattened', $documents[0]->getType());
        self::assertSame('doc_1', $documents[0]->getDerivedFrom());
        self::assertNull($documents[0]->getFileUrl());
        self::assertSame(array('orderId' => 'ord_1'), $documents[0]->getMetadata());
        self::assertSame('2027-01-01T10:00:00.000Z', $documents[0]->getExpiresAt());
        self::assertSame('doc_1', $documents[1]->getId());
        self::assertSame(1024, $documents[1]->getSize());
        self::assertNull($documents[1]->getFileUrl());
        self::assertNull($documents[1]->getMetadata());
        self::assertNull($documents[1]->getExpiresAt());
    }

    public function testListDocumentsParsesADocumentWithoutASize(): void
    {
        $body = '{"documents":[{"id":"doc_3","status":"processing","type":"from_html","createdAt":"2026-12-03T10:00:00.000Z"},{"id":"doc_2","status":"completed","type":"from_html","size":2048,"createdAt":"2026-12-02T10:00:00.000Z"}],"hasMore":false}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $documents = $client->listDocuments()->getDocuments();

        self::assertCount(2, $documents);
        self::assertSame('processing', $documents[0]->getStatus());
        self::assertNull($documents[0]->getSize());
        self::assertSame(2048, $documents[1]->getSize());
    }

    public function testListEnvelopesParsesADraftWhoseRecipientHasNoEmail(): void
    {
        $body = '{"envelopes":[{"id":"env_3","status":"draft","documents":[{"sourceDocumentId":"doc_1","status":"pending","recipients":[{"status":"pending","embedded":false,"autoSign":false,"sendSignedCopy":true,"fields":[]}]}],"createdAt":"2026-12-03T10:00:00.000Z"}],"hasMore":false}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $envelopes = $client->listEnvelopes(array('status' => array('draft')))->getEnvelopes();

        self::assertCount(1, $envelopes);
        self::assertSame('draft', $envelopes[0]->getStatus());
        $recipient = $envelopes[0]->getDocuments()[0]->getRecipients()[0];
        self::assertNull($recipient->getEmail());
        self::assertSame('pending', $recipient->getStatus());
        self::assertSame(array(), $recipient->getFields());
    }

    public function testListEnvelopesSendsItsFiltersAndParsesFieldsWithNameAndTypeOnly(): void
    {
        $body = '{"envelopes":[{"id":"env_2","status":"in_progress","template":{"id":"tpl_123","version":2},"brandingId":"brd_123","documents":[{"sourceDocumentId":"doc_1","recipients":[{"recipientId":"rcp_123","email":"anna@example.com","status":"pending","embedded":true,"fields":[{"name":"full_name","type":"text"},{"name":"signature","type":"signature"}]}],"status":"pending"}],"createdAt":"2026-12-02T10:00:00.000Z","expiresAt":"2027-01-01T10:00:00.000Z","metadata":{"customerId":"cus_123"}}],"hasMore":false}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $list = $client->listEnvelopes(array(
            'status' => array(EnvelopeStatus::CREATED, EnvelopeStatus::IN_PROGRESS),
            'source' => EnvelopeSource::API,
            'recipientEmail' => 'anna+signer@example.com',
            'recipientId' => 'rcp_123',
            'templateId' => 'tpl_123',
            'brandingId' => 'brd_123',
            'documentId' => 'doc_1',
            'metadata' => array('customerId' => 'cus_123'),
            'completedAfter' => '2026-12-01',
            'completedBefore' => new \DateTimeImmutable('2027-01-01T00:00:00Z'),
            'expiresAfter' => new \DateTimeImmutable('2026-12-15T09:30:00+01:00'),
            'expiresBefore' => '2027-02-01T00:00:00Z',
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/envelopes', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(
            'status=created%2Cin_progress&source=api&recipientEmail=anna%2Bsigner%40example.com&recipientId=rcp_123'
                . '&templateId=tpl_123&brandingId=brd_123&documentId=doc_1&metadata%5BcustomerId%5D=cus_123'
                . '&completedAfter=2026-12-01&completedBefore=2027-01-01T00%3A00%3A00.000Z'
                . '&expiresAfter=2026-12-15T08%3A30%3A00.000Z&expiresBefore=2027-02-01T00%3A00%3A00Z',
            parse_url($request->getUrl(), PHP_URL_QUERY)
        );

        self::assertInstanceOf(ListEnvelopesResponse::class, $list);
        self::assertFalse($list->hasMore());
        $envelopes = $list->getEnvelopes();
        self::assertCount(1, $envelopes);
        self::assertSame('env_2', $envelopes[0]->getId());
        self::assertSame(EnvelopeStatus::IN_PROGRESS, $envelopes[0]->getStatus());
        self::assertSame('brd_123', $envelopes[0]->getBrandingId());
        self::assertSame(array('customerId' => 'cus_123'), $envelopes[0]->getMetadata());
        $template = $envelopes[0]->getTemplate();
        self::assertNotNull($template);
        self::assertSame(2, $template->getVersion());
        $fields = $envelopes[0]->getDocuments()[0]->getRecipients()[0]->getFields();
        self::assertCount(2, $fields);
        self::assertSame('full_name', $fields[0]->getName());
        self::assertSame(DocumentFieldType::TEXT, $fields[0]->getType());
        self::assertNull($fields[0]->getValue());
        self::assertNull($fields[0]->isChecked());
        self::assertNull($fields[0]->getSource());
        self::assertSame(DocumentFieldType::SIGNATURE, $fields[1]->getType());
    }

    public function testEnvelopeSourceExposesApiAndDashboard(): void
    {
        self::assertSame('api', EnvelopeSource::API);
        self::assertSame('dashboard', EnvelopeSource::DASHBOARD);
    }

    public function testListWebhooksSendsItsFiltersAndParsesWebhooksWithoutASecret(): void
    {
        $body = '{"webhooks":[' . $this->successfulWebhookResponseBodyWithoutSecret() . '],"hasMore":false}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $list = $client->listWebhooks(array(
            'status' => array(WebhookStatus::ACTIVE, WebhookStatus::DISABLED),
            'eventType' => array(WebhookEventType::ENVELOPE_SENT, WebhookEventType::ENVELOPE_COMPLETED),
            'url' => 'https://example.com/hook?tenant=a b',
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/webhooks', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(
            'status=active%2Cdisabled&eventType=envelope.sent%2Cenvelope.completed'
                . '&url=https%3A%2F%2Fexample.com%2Fhook%3Ftenant%3Da%20b',
            parse_url($request->getUrl(), PHP_URL_QUERY)
        );

        self::assertInstanceOf(ListWebhooksResponse::class, $list);
        self::assertFalse($list->hasMore());
        $webhooks = $list->getWebhooks();
        self::assertCount(1, $webhooks);
        self::assertSame('wh_123', $webhooks[0]->getId());
        self::assertSame(array(WebhookEventType::ENVELOPE_SENT), $webhooks[0]->getEventTypes());
        self::assertNull($webhooks[0]->getSecret());
    }

    public function testListRecipientsSendsItsFiltersAndParsesRecipients(): void
    {
        $body = '{"recipients":[' . $this->successfulRecipientResponseBody() . ',{"id":"rcp_456","email":"anna@example.com","signature":{"status":"active"}}],"hasMore":true}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $list = $client->listRecipients(array(
            'email' => 'Anna+Signer@Example.com',
            'name' => 'Anna Smith',
            'signatureStatus' => array(StoredSignatureStatus::ACTIVE, StoredSignatureStatus::PENDING),
            'envelopeId' => 'env_1',
            'metadata' => array('customerId' => 'cus_123'),
            'lastUsedAfter' => new \DateTimeImmutable('2026-12-01T00:00:00Z'),
            'lastUsedBefore' => '2027-01-01',
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/recipients', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(
            'email=Anna%2BSigner%40Example.com&name=Anna%20Smith&signatureStatus=active%2Cpending&envelopeId=env_1'
                . '&metadata%5BcustomerId%5D=cus_123&lastUsedAfter=2026-12-01T00%3A00%3A00.000Z&lastUsedBefore=2027-01-01',
            parse_url($request->getUrl(), PHP_URL_QUERY)
        );

        self::assertInstanceOf(ListRecipientsResponse::class, $list);
        self::assertTrue($list->hasMore());
        $recipients = $list->getRecipients();
        self::assertCount(2, $recipients);
        self::assertSame('rcp_123', $recipients[0]->getId());
        self::assertSame('rcp_456', $recipients[1]->getId());
        self::assertNull($recipients[1]->getName());
        self::assertNull($recipients[1]->getCreatedAt());
        $signature = $recipients[1]->getSignature();
        self::assertNotNull($signature);
        self::assertSame(StoredSignatureStatus::ACTIVE, $signature->getStatus());
    }

    public function testListRecipientsStillFindsRecipientsByEmailAlone(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, '{"recipients":[],"hasMore":false}'));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $list = $client->listRecipients(array('email' => 'Anna@Example.com'));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            'https://api-sandbox.pdfgate.com/recipients?email=Anna%40Example.com',
            $request->getUrl()
        );
        self::assertSame(array(), $list->getRecipients());
    }

    public function testListBrandingsSendsItsFiltersWithIsDefaultInLowerCaseAndParsesBrandings(): void
    {
        $body = '{"brandings":[' . $this->successfulBrandingResponseBody() . ',' . $this->successfulBrandingResponseBodyWithoutOptionalFields() . '],"hasMore":false}';
        $urls = array();

        foreach (array(true, false) as $isDefault) {
            $transport = new RecordingTransport(new HttpResponse(200, $body));
            $client = PdfGateClient::createWithTransport('test_key_123', $transport);

            $list = $client->listBrandings(array(
                'name' => 'Acme Corp',
                'isDefault' => $isDefault,
                'metadata' => array('brand' => 'acme'),
            ));

            $request = $transport->lastRequest;
            self::assertNotNull($request);
            self::assertSame('GET', $request->getMethod());
            $urls[] = $request->getUrl();

            self::assertInstanceOf(ListBrandingsResponse::class, $list);
            self::assertFalse($list->hasMore());
            $brandings = $list->getBrandings();
            self::assertCount(2, $brandings);
            self::assertSame('brd_123', $brandings[0]->getId());
            self::assertSame('brd_456', $brandings[1]->getId());
            self::assertFalse($brandings[1]->isDefault());
        }

        self::assertSame(
            array(
                'https://api-sandbox.pdfgate.com/brandings?name=Acme%20Corp&isDefault=true&metadata%5Bbrand%5D=acme',
                'https://api-sandbox.pdfgate.com/brandings?name=Acme%20Corp&isDefault=false&metadata%5Bbrand%5D=acme',
            ),
            $urls
        );
    }

    public function testListSigningTemplatesSendsItsFiltersAndParsesThePage(): void
    {
        $body = '{"signingTemplates":[' . $this->successfulSigningTemplateResponseBody() . ',' . $this->successfulSigningTemplateResponseBodyWithoutOptionalFields() . '],"hasMore":true}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $list = $client->listSigningTemplates(array(
            'name' => 'Employment contract',
            'documentId' => 'tdoc_123',
            'role' => 'employee',
            'metadata' => array('department' => 'hr', 'year' => 2026, 'active' => true),
            'limit' => 2,
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/signing-templates', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(
            'name=Employment%20contract&documentId=tdoc_123&role=employee&metadata%5Bdepartment%5D=hr'
                . '&metadata%5Byear%5D=2026&metadata%5Bactive%5D=true&limit=2',
            parse_url($request->getUrl(), PHP_URL_QUERY)
        );

        self::assertInstanceOf(ListSigningTemplatesResponse::class, $list);
        self::assertTrue($list->hasMore());
        $signingTemplates = $list->getSigningTemplates();
        self::assertCount(2, $signingTemplates);
        self::assertSame('tpl_123', $signingTemplates[0]->getId());
        self::assertSame(2, $signingTemplates[0]->getVersion());
        self::assertSame('tpl_456', $signingTemplates[1]->getId());
        self::assertNull($signingTemplates[1]->getVersion());
    }

    /**
     * The six list methods with their path and the key of their records.
     *
     * @return array<string,array{path: string, key: string}>
     */
    private function listMethods(): array
    {
        return array(
            'listDocuments' => array('path' => '/documents', 'key' => 'documents'),
            'listEnvelopes' => array('path' => '/envelopes', 'key' => 'envelopes'),
            'listWebhooks' => array('path' => '/webhooks', 'key' => 'webhooks'),
            'listRecipients' => array('path' => '/recipients', 'key' => 'recipients'),
            'listSigningTemplates' => array('path' => '/signing-templates', 'key' => 'signingTemplates'),
            'listBrandings' => array('path' => '/brandings', 'key' => 'brandings'),
        );
    }

    /**
     * Calls one list method by its name and returns its records and hasMore.
     *
     * @param array<string,mixed> $query
     * @return array{records: list<object>, hasMore: bool}
     */
    private function callList(PdfGateClient $client, string $method, array $query): array
    {
        switch ($method) {
            case 'listDocuments':
                $list = $client->listDocuments($query);

                return array('records' => $list->getDocuments(), 'hasMore' => $list->hasMore());
            case 'listEnvelopes':
                $list = $client->listEnvelopes($query);

                return array('records' => $list->getEnvelopes(), 'hasMore' => $list->hasMore());
            case 'listWebhooks':
                $list = $client->listWebhooks($query);

                return array('records' => $list->getWebhooks(), 'hasMore' => $list->hasMore());
            case 'listRecipients':
                $list = $client->listRecipients($query);

                return array('records' => $list->getRecipients(), 'hasMore' => $list->hasMore());
            case 'listSigningTemplates':
                $list = $client->listSigningTemplates($query);

                return array('records' => $list->getSigningTemplates(), 'hasMore' => $list->hasMore());
            case 'listBrandings':
                $list = $client->listBrandings($query);

                return array('records' => $list->getBrandings(), 'hasMore' => $list->hasMore());
        }

        throw new RuntimeException('Unknown list method ' . $method);
    }

    public function testGetSigningTemplateUsesGetEndpointAndEncodesPathSegment(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulSigningTemplateResponseBodyWithoutOptionalFields()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $template = $client->getSigningTemplate('tpl/456');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('/signing-template/tpl%2F456', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertNull(parse_url($request->getUrl(), PHP_URL_QUERY));
        self::assertNull($request->getJsonBody());
        self::assertNull($request->getMultipartBody());
        self::assertSame('tpl_456', $template->getId());
        self::assertSame('Employment contract', $template->getName());
        self::assertNull($template->getVersion());
        self::assertNull($template->getUpdatedAt());
    }

    public function testGetSigningTemplateRejectsEmptySigningTemplateId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulSigningTemplateResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Signing template ID cannot be empty.');

        $client->getSigningTemplate('  ');
    }

    public function testUpdateSigningTemplateSendsPatchWithOnlyTheGivenFields(): void
    {
        $bodies = array();
        $requests = array(
            array('name' => 'Employment contract 2026'),
            array('metadata' => array('department' => 'hr', 'year' => '2026')),
            array('documents' => array(array('sourceDocumentId' => 'doc_456', 'name' => 'Contract'))),
        );

        foreach ($requests as $payload) {
            $transport = new RecordingTransport(new HttpResponse(200, $this->successfulSigningTemplateResponseBody()));
            $client = PdfGateClient::createWithTransport('test_key_123', $transport);

            $template = $client->updateSigningTemplate('tpl_123', $payload);

            $request = $transport->lastRequest;
            self::assertNotNull($request);
            self::assertSame('PATCH', $request->getMethod());
            self::assertSame('https://api-sandbox.pdfgate.com/signing-template/tpl_123', $request->getUrl());
            self::assertNull($request->getMultipartBody());
            $sent = $request->getJsonBody();
            self::assertNotNull($sent);
            self::assertArrayNotHasKey('id', $sent);
            $bodies[] = $sent;
            self::assertInstanceOf(PdfGateSigningTemplate::class, $template);
            self::assertSame('tpl_123', $template->getId());
        }

        self::assertSame($requests, $bodies);
    }

    public function testUpdateSigningTemplateSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulSigningTemplateResponseBodyWithoutOptionalFields()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->updateSigningTemplate('tpl_456', array(
            'metadata' => array(),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('{"metadata":{}}', json_encode($request->getJsonBody()));
    }

    public function testCreateSigningTemplateSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSigningTemplateResponseBodyWithoutOptionalFields()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createSigningTemplate(array(
            'name' => 'Employment contract',
            'documents' => array(
                array('sourceDocumentId' => 'doc_123', 'name' => 'Contract'),
            ),
            'metadata' => array(),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(
            '{"name":"Employment contract","documents":[{"sourceDocumentId":"doc_123","name":"Contract"}],"metadata":{}}',
            json_encode($request->getJsonBody())
        );
    }

    public function testCreateSigningTemplateEnvelopeSendsEmptyMetadataAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSigningTemplateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createSigningTemplateEnvelope('tpl_456', array(
            'requesterName' => 'John Doe',
            'documents' => array(
                array(
                    'documentId' => 'doc_123',
                    'recipients' => array(
                        array('role' => 'employee', 'email' => 'anna@example.com', 'name' => 'Anna Smith'),
                    ),
                ),
            ),
            'metadata' => array(),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertStringEndsWith(',"metadata":{}}', (string) json_encode($request->getJsonBody()));
    }

    public function testUpdateSigningTemplateRejectsEmptySigningTemplateId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulSigningTemplateResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Signing template ID cannot be empty.');

        $client->updateSigningTemplate('', array('name' => 'Employment contract 2026'));
    }

    public function testDeleteSigningTemplateSendsDeleteRequestWithoutBody(): void
    {
        $transport = new RecordingTransport(new HttpResponse(204, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->deleteSigningTemplate('tpl_123');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame('https://api-sandbox.pdfgate.com/signing-template/tpl_123', $request->getUrl());
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getJsonBody());
        self::assertNull($request->getMultipartBody());
    }

    public function testDeleteSigningTemplateRejectsEmptySigningTemplateId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(204, ''));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Signing template ID cannot be empty.');

        $client->deleteSigningTemplate('');
    }

    public function testCreateSigningTemplateEnvelopePostsTheEnvelopeWithoutTheTemplateIdInTheBodyAndParsesTheTemplate(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSigningTemplateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $payload = array(
            'requesterName' => 'John Doe',
            'requestSubject' => 'Please sign {{documentName}}',
            'requestNote' => 'Please sign before Friday.',
            'expiresInDays' => 30,
            'viewers' => array(
                array('email' => 'vera@example.com', 'name' => 'Vera Viewer'),
            ),
            'metadata' => array('customerId' => 'cus_123'),
            'documents' => array(
                array(
                    'documentId' => 'tdoc_123',
                    'name' => 'Contract for Anna',
                    'recipients' => array(
                        array(
                            'role' => 'employee',
                            'email' => 'anna@example.com',
                            'name' => 'Anna Smith',
                            'signingOrder' => 1,
                            'embedded' => true,
                        ),
                        array(
                            'role' => 'manager',
                            'recipientId' => 'rcp_123',
                            'signingOrder' => 2,
                            'autoSign' => true,
                            'sendSignedCopy' => false,
                        ),
                    ),
                ),
            ),
        );

        $envelope = $client->createSigningTemplateEnvelope('tpl_123', $payload);

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api-sandbox.pdfgate.com/signing-template/tpl_123/envelope', $request->getUrl());
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getMultipartBody());
        $sent = $request->getJsonBody();
        self::assertNotNull($sent);
        self::assertSame($payload, $sent);
        self::assertArrayNotHasKey('id', $sent);
        self::assertArrayNotHasKey('brandingId', $sent);
        self::assertArrayNotHasKey('sourceDocumentId', $sent['documents'][0]);

        self::assertInstanceOf(PdfGateEnvelope::class, $envelope);
        self::assertSame('env_123', $envelope->getId());
        self::assertSame(EnvelopeStatus::CREATED, $envelope->getStatus());
        $template = $envelope->getTemplate();
        self::assertInstanceOf(EnvelopeTemplateResponse::class, $template);
        self::assertSame('tpl_123', $template->getId());
        self::assertSame(2, $template->getVersion());
        self::assertSame('edoc_123', $envelope->getDocuments()[0]->getSourceDocumentId());
        self::assertCount(2, $envelope->getDocuments()[0]->getRecipients());
    }

    public function testCreateSigningTemplateEnvelopeLeavesTheDocumentNameOutWhenNotGiven(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSigningTemplateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createSigningTemplateEnvelope('tpl/123', array(
            'requesterName' => 'John Doe',
            'documents' => array(
                array(
                    'documentId' => 'tdoc_123',
                    'recipients' => array(
                        array('role' => 'employee', 'recipientId' => 'rcp_123'),
                    ),
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('/signing-template/tpl%2F123/envelope', parse_url($request->getUrl(), PHP_URL_PATH));
        self::assertSame(
            array(
                'requesterName' => 'John Doe',
                'documents' => array(
                    array(
                        'documentId' => 'tdoc_123',
                        'recipients' => array(
                            array('role' => 'employee', 'recipientId' => 'rcp_123'),
                        ),
                    ),
                ),
            ),
            $request->getJsonBody()
        );
    }

    public function testCreateSigningTemplateEnvelopeSendsNullBrandingIdAsJsonNull(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSigningTemplateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createSigningTemplateEnvelope('tpl_123', array(
            'requesterName' => 'John Doe',
            'brandingId' => null,
            'documents' => array(
                array(
                    'documentId' => 'tdoc_123',
                    'recipients' => array(
                        array('role' => 'employee', 'recipientId' => 'rcp_123'),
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
        self::assertArrayNotHasKey('id', $sent);
    }

    public function testCreateSigningTemplateEnvelopeForwardsBrandingId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSigningTemplateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $client->createSigningTemplateEnvelope('tpl_123', array(
            'requesterName' => 'John Doe',
            'brandingId' => 'brd_123',
            'documents' => array(
                array(
                    'documentId' => 'tdoc_123',
                    'recipients' => array(
                        array('role' => 'employee', 'recipientId' => 'rcp_123'),
                    ),
                ),
            ),
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        $sent = $request->getJsonBody();
        self::assertNotNull($sent);
        self::assertSame('brd_123', $sent['brandingId']);
    }

    public function testCreateSigningTemplateEnvelopeRejectsEmptySigningTemplateId(): void
    {
        $transport = new RecordingTransport(new HttpResponse(201, $this->successfulSigningTemplateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Signing template ID cannot be empty.');

        $client->createSigningTemplateEnvelope(' ', array(
            'requesterName' => 'John Doe',
            'documents' => array(
                array(
                    'documentId' => 'tdoc_123',
                    'recipients' => array(
                        array('role' => 'employee', 'recipientId' => 'rcp_123'),
                    ),
                ),
            ),
        ));
    }

    public function testGetEnvelopeParsesTheTemplateOfAnEnvelopeCreatedFromASigningTemplate(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulSigningTemplateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $envelope = $client->getEnvelope('env_123');

        $template = $envelope->getTemplate();
        self::assertNotNull($template);
        self::assertSame('tpl_123', $template->getId());
        self::assertSame(2, $template->getVersion());
    }

    public function testGetEnvelopeReturnsNullTemplateWhenTheEnvelopeWasNotCreatedFromASigningTemplate(): void
    {
        $transport = new RecordingTransport(new HttpResponse(200, $this->successfulCreateEnvelopeResponseBody()));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $envelope = $client->getEnvelope('69c0fa44f83ca6a7015f1c8c');

        self::assertNull($envelope->getTemplate());
    }

    public function testGetEnvelopeRejectsATemplateThatIsNotAnObject(): void
    {
        $body = '{"id":"env_1","status":"created","createdAt":"2026-01-01T00:00:00.000Z","template":"tpl_123","documents":[]}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Expected "template" to be an object in envelope response.');

        $client->getEnvelope('env_1');
    }

    public function testGetEnvelopeRejectsATemplateWithoutVersion(): void
    {
        $body = '{"id":"env_1","status":"created","createdAt":"2026-01-01T00:00:00.000Z","template":{"id":"tpl_123"},"documents":[]}';
        $transport = new RecordingTransport(new HttpResponse(200, $body));
        $client = PdfGateClient::createWithTransport('test_key_123', $transport);

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Missing "version" in envelope template response.');

        $client->getEnvelope('env_1');
    }

    private function successfulSigningTemplateResponseBody(): string
    {
        return '{"id":"tpl_123","name":"Employment contract","version":2,"documents":[{"documentId":"tdoc_123","name":"Contract","roles":[{"name":"employee","fields":[{"name":"employee_name","type":"text","required":true,"page":1,"description":"Your full name","maxLength":80,"disabled":false,"value":"Anna"},{"name":"start_date","type":"datetime","required":true,"page":1,"format":"dd/mm/yyyy","disabled":false,"autoFill":true},{"name":"contract_type","type":"select","required":false,"page":1,"options":[{"label":"Full time","value":"full"},{"label":"Part time"}]},{"name":"remote","type":"radio","required":false,"options":[{"label":"Yes","value":"yes"},{"label":"No","value":"no"}]}]},{"name":"manager","fields":[{"name":"manager_signature","type":"signature","required":true,"page":2},{"name":"approved","type":"checkbox","required":false,"checked":true}]}]}],"metadata":{"department":"hr"},"createdAt":"2026-01-01T00:00:00.000Z","updatedAt":"2026-01-02T00:00:00.000Z"}';
    }

    private function successfulSigningTemplateResponseBodyWithoutOptionalFields(): string
    {
        return '{"id":"tpl_456","name":"Employment contract","documents":[{"documentId":"tdoc_456","name":"Contract","roles":[{"name":"Recipient 1","fields":[]}]}],"createdAt":"2026-01-01T00:00:00.000Z"}';
    }

    private function successfulSigningTemplateEnvelopeResponseBody(): string
    {
        return '{"id":"env_123","status":"created","template":{"id":"tpl_123","version":2},"documents":[{"sourceDocumentId":"edoc_123","recipients":[{"recipientId":"rcp_456","email":"anna@example.com","role":"employee","status":"pending","embedded":true,"fields":[]},{"recipientId":"rcp_123","email":"john@example.com","role":"manager","status":"pending","autoSign":true,"fields":[]}],"status":"pending"}],"createdAt":"2026-01-01T00:00:00.000Z"}';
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
