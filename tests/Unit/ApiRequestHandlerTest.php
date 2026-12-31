<?php

declare(strict_types=1);

namespace PdfGate\Tests\Unit;

use PdfGate\Exception\ApiException;
use PdfGate\Exception\TransportException;
use PdfGate\Http\ApiRequestHandler;
use PdfGate\Http\HttpRequest;
use PdfGate\Http\HttpResponse;
use PdfGate\Http\HttpTransportInterface;
use PHPUnit\Framework\TestCase;

final class ApiRequestHandlerTest extends TestCase
{
    public function testPostJsonResponseThrowsWhenJsonCannotBeDecoded(): void
    {
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            new StaticResponseTransport(new HttpResponse(200, '{invalid-json'))
        );

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Failed to decode JSON response body.');

        $handler->postJson('/v1/generate/pdf', array('html' => '<p>Hello</p>'));
    }

    public function testPostJsonResponseThrowsWhenJsonIsNotAnObject(): void
    {
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            new StaticResponseTransport(new HttpResponse(200, '["not","an","object"]'))
        );

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('Expected JSON object response body.');

        $handler->postJson('/v1/generate/pdf', array('html' => '<p>Hello</p>'));
    }

    public function testPostJsonResponseAcceptsEmptyJsonObject(): void
    {
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            new StaticResponseTransport(new HttpResponse(200, '{}'))
        );

        $result = $handler->postJson('/v1/generate/pdf', array('html' => '<p>Hello</p>'));

        self::assertSame(array(), $result);
    }

    public function testPostJsonResponseDecodesNestedObjectsRecursively(): void
    {
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            new StaticResponseTransport(new HttpResponse(200, '{"id":"env_123","documents":[{"recipients":[{"fields":[{"name":"signature","type":"signature"}]}]}]}'))
        );

        $result = $handler->postJson('/envelope', array('requesterName' => 'John Doe', 'documents' => array()));

        self::assertSame('signature', $result['documents'][0]['recipients'][0]['fields'][0]['name']);
        self::assertSame('signature', $result['documents'][0]['recipients'][0]['fields'][0]['type']);
    }

    public function testPostJsonResponseOmitsNullFieldsRecursively(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"env_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson('/envelope', array(
            'requesterName' => 'John Doe',
            'metadata' => null,
            'documents' => array(
                array(
                    'sourceDocumentId' => 'doc_123',
                    'name' => 'Agreement',
                    'recipients' => array(
                        array(
                            'email' => 'anna@example.com',
                            'name' => 'Anna',
                            'role' => null,
                        ),
                    ),
                ),
            ),
        ));

        self::assertArrayNotHasKey('metadata', $transport->lastRequest->getJsonBody());
        self::assertArrayNotHasKey('role', $transport->lastRequest->getJsonBody()['documents'][0]['recipients'][0]);
    }

    public function testPostJsonKeepsNullOfNullableKeysAndOmitsOtherNulls(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"env_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson(
            '/envelope',
            array(
                'requesterName' => 'John Doe',
                'brandingId' => null,
                'metadata' => null,
            ),
            array('brandingId')
        );

        $body = $transport->lastRequest->getJsonBody();
        self::assertNotNull($body);
        self::assertArrayHasKey('brandingId', $body);
        self::assertNull($body['brandingId']);
        self::assertArrayNotHasKey('metadata', $body);
        self::assertSame('John Doe', $body['requesterName']);
    }

    public function testPostJsonLeavesNullableKeyOutWhenNotGiven(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"env_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson('/envelope', array('requesterName' => 'John Doe'), array('brandingId'));

        self::assertSame(array('requesterName' => 'John Doe'), $transport->lastRequest->getJsonBody());
    }

    public function testPostJsonSendsEmptyArrayOfObjectKeyAsEmptyJsonObject(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"rec_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson('/recipient', array('name' => 'Anna Smith', 'metadata' => array()), array(), array('metadata'));

        self::assertSame('{"name":"Anna Smith","metadata":{}}', json_encode($transport->lastRequest->getJsonBody()));
    }

    public function testPostJsonKeepsFilledValueOfObjectKeyAndEmptyArrayOfOtherKeys(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"env_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson(
            '/envelope',
            array('documents' => array(), 'metadata' => array('orderId' => 'ord_1')),
            array(),
            array('metadata')
        );

        self::assertSame(
            '{"documents":[],"metadata":{"orderId":"ord_1"}}',
            json_encode($transport->lastRequest->getJsonBody())
        );
    }

    public function testPostJsonKeepsValueOfNullableKeyWhenNotNull(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"env_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson('/envelope', array('brandingId' => 'brd_123'), array('brandingId'));

        self::assertSame(array('brandingId' => 'brd_123'), $transport->lastRequest->getJsonBody());
    }

    public function testPatchJsonKeepsNullOfNullableKeysAndOmitsOtherNulls(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"brd_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->patchJson(
            '/branding/brd_123',
            array(
                'name' => null,
                'primaryColor' => null,
            ),
            array('primaryColor')
        );

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('PATCH', $request->getMethod());
        self::assertSame(array('primaryColor' => null), $request->getJsonBody());
    }

    public function testPatchJsonSendsEmptyArrayOfObjectKeysAsAnEmptyJsonObject(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"brd_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->patchJson(
            '/branding/brd_123',
            array(
                'metadata' => array(),
                'documentIds' => array(),
            ),
            array(),
            array('metadata')
        );

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('{"metadata":{},"documentIds":[]}', json_encode($request->getJsonBody()));
    }

    public function testPatchJsonLeavesAFilledArrayOfObjectKeysAsItIs(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"brd_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->patchJson(
            '/branding/brd_123',
            array('metadata' => array('team' => 'legal')),
            array(),
            array('metadata')
        );

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame(array('metadata' => array('team' => 'legal')), $request->getJsonBody());
    }

    public function testPatchMultipartSendsMultipartPayloadAndAuthHeader(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"brd_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );
        $logo = new \CURLFile(__FILE__, 'image/png', 'logo.png');

        $result = $handler->patchMultipart('/branding/brd_123', array(
            'logo' => $logo,
            'name' => null,
            'primaryColor' => '',
            'isDefault' => false,
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('PATCH', $request->getMethod());
        self::assertSame('https://api.pdfgate.com/branding/brd_123', $request->getUrl());
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getJsonBody());
        self::assertSame(
            array('logo' => $logo, 'primaryColor' => '', 'isDefault' => false),
            $request->getMultipartBody()
        );
        self::assertSame(60, $request->getTimeout());
        self::assertSame('brd_123', $result['id']);
    }

    public function testPatchMultipartThrowsApiExceptionOnNonSuccessStatusCode(): void
    {
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            new StaticResponseTransport(new HttpResponse(404, '{"message":"not found"}'))
        );

        $this->expectException(ApiException::class);

        $handler->patchMultipart('/branding/brd_missing', array('name' => 'Acme'));
    }

    public function testPostJsonResponseThrowsApiExceptionOnNonSuccessStatusCode(): void
    {
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            new StaticResponseTransport(new HttpResponse(400, '{"error":"bad request"}'))
        );

        try {
            $handler->postJson('/v1/generate/pdf', array('html' => '<p>Hello</p>'));
            self::fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            self::assertSame(400, $e->getStatusCode());
            self::assertStringContainsString('bad request', $e->getMessage());
        }
    }

    public function testPostMultipartJsonResponseSendsMultipartPayloadAndAuthHeader(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"doc_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postMultipart('/watermark/pdf', array(
            'documentId' => 'source_123',
            'type' => 'text',
            'text' => 'watermark',
            'jsonResponse' => true,
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.pdfgate.com/watermark/pdf', $request->getUrl());
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertSame(null, $request->getJsonBody());
        self::assertSame('source_123', $request->getMultipartBody()['documentId']);
        self::assertSame('text', $request->getMultipartBody()['type']);
        self::assertSame('watermark', $request->getMultipartBody()['text']);
        self::assertSame(true, $request->getMultipartBody()['jsonResponse']);
        self::assertSame(180, $request->getTimeout());
    }

    public function testPostMultipartJsonResponseDecodesJsonObjectResponse(): void
    {
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            new StaticResponseTransport(new HttpResponse(200, '{"id":"6642381c5c61","status":"completed"}'))
        );

        $result = $handler->postMultipart('/watermark/pdf', array(
            'documentId' => 'source_123',
            'type' => 'text',
            'text' => 'watermark',
        ));

        self::assertSame('6642381c5c61', $result['id']);
        self::assertSame('completed', $result['status']);
    }

    public function testPostMultipartJsonResponseSupportsUploadEndpoint(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"doc_upload_123","status":"completed"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );
        $file = new \CURLFile(__FILE__, 'application/pdf', 'upload.pdf');

        $handler->postMultipart('/upload', array(
            'file' => $file,
            'jsonResponse' => true,
        ));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.pdfgate.com/upload', $request->getUrl());
        self::assertNull($request->getJsonBody());
        self::assertSame($file, $request->getMultipartBody()['file']);
        self::assertSame(true, $request->getMultipartBody()['jsonResponse']);
        self::assertSame(60, $request->getTimeout());
    }

    public function testGetJsonResponseSendsGetRequestWithQueryAndAuthHeader(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"doc_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->getJson('/document/doc_123', array('preSignedUrlExpiresIn' => 1200));

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame(
            'https://api.pdfgate.com/document/doc_123?preSignedUrlExpiresIn=1200',
            $request->getUrl()
        );
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertSame(null, $request->getJsonBody());
        self::assertSame(null, $request->getMultipartBody());
        self::assertSame(60, $request->getTimeout());
    }

    public function testGetJsonResponseDecodesJsonObjectResponse(): void
    {
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            new StaticResponseTransport(new HttpResponse(200, '{"id":"6642381c5c61","status":"completed"}'))
        );

        $result = $handler->getJson('/document/6642381c5c61');

        self::assertSame('6642381c5c61', $result['id']);
        self::assertSame('completed', $result['status']);
    }

    public function testDeleteJsonSendsDeleteRequestWithoutBodyAndDecodesJsonObjectResponse(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"rcp_123","signature":{"status":"revoked"}}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $result = $handler->deleteJson('/recipient/rcp_123/signature');

        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('DELETE', $request->getMethod());
        self::assertSame('https://api.pdfgate.com/recipient/rcp_123/signature', $request->getUrl());
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getJsonBody());
        self::assertNull($request->getMultipartBody());
        self::assertSame(60, $request->getTimeout());
        self::assertSame('rcp_123', $result['id']);
        self::assertSame(array('status' => 'revoked'), $result['signature']);
    }

    public function testDeleteJsonThrowsApiExceptionOnNonSuccessStatusCode(): void
    {
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            new StaticResponseTransport(new HttpResponse(404, '{"message":"Recipient not found"}'))
        );

        $this->expectException(ApiException::class);

        $handler->deleteJson('/recipient/rcp_missing/signature');
    }

    public function testGetBinaryResponseSendsGetRequestAndReturnsRawBody(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '%PDF-1.7 binary'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $result = $handler->getBinary('/file/doc_123');

        self::assertSame('%PDF-1.7 binary', $result);
        $request = $transport->lastRequest;
        self::assertNotNull($request);
        self::assertSame('GET', $request->getMethod());
        self::assertSame('https://api.pdfgate.com/file/doc_123', $request->getUrl());
        self::assertSame('Bearer test_key_123', $request->getHeaders()['Authorization']);
        self::assertNull($request->getJsonBody());
        self::assertNull($request->getMultipartBody());
        self::assertSame(60, $request->getTimeout());
    }

    public function testGetBinaryResponseThrowsApiExceptionOnNonSuccessStatusCode(): void
    {
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            new StaticResponseTransport(new HttpResponse(404, '{"error":"not found"}'))
        );

        try {
            $handler->getBinary('/file/missing_doc');
            self::fail('Expected ApiException was not thrown.');
        } catch (ApiException $e) {
            self::assertSame(404, $e->getStatusCode());
            self::assertStringContainsString('not found', $e->getMessage());
        }
    }

    public function testPostJsonGenerateRequestUsesExtendedTimeout(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"doc_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson('/v1/generate/pdf', array('html' => '<p>Hello</p>'));

        self::assertSame(900, $transport->lastRequest->getTimeout());
    }

    public function testPostJsonProtectRequestUsesMediumTimeout(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"doc_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson('/protect/pdf', array('documentId' => 'doc_123'));

        self::assertSame(180, $transport->lastRequest->getTimeout());
    }

    public function testPostJsonCompressRequestUsesMediumTimeout(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"doc_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson('/compress/pdf', array('documentId' => 'doc_123'));

        self::assertSame(180, $transport->lastRequest->getTimeout());
    }

    public function testPostJsonFlattenRequestUsesMediumTimeout(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"doc_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson('/forms/flatten', array('documentId' => 'doc_123'));

        self::assertSame(180, $transport->lastRequest->getTimeout());
    }

    public function testPostJsonUsesDefaultTimeoutForOtherEndpoints(): void
    {
        $transport = new RecordingResponseTransport(new HttpResponse(200, '{"id":"doc_123"}'));
        $handler = new ApiRequestHandler(
            'https://api.pdfgate.com',
            'test_key_123',
            $transport
        );

        $handler->postJson('/forms/extract-data', array('documentId' => 'doc_123'));

        self::assertSame(60, $transport->lastRequest->getTimeout());
    }
}

final class StaticResponseTransport implements HttpTransportInterface
{
    /** @var HttpResponse */
    private $response;

    public function __construct(HttpResponse $response)
    {
        $this->response = $response;
    }

    public function send(HttpRequest $request): HttpResponse
    {
        return $this->response;
    }
}

final class RecordingResponseTransport implements HttpTransportInterface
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
