<?php

declare(strict_types=1);

namespace PdfGate;

use PdfGate\Dto\EmbedLinkResponse;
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
use PdfGate\Exception\InvalidArgumentException;
use PdfGate\Exception\InvalidConfigurationException;
use PdfGate\Exception\TransportException;
use PdfGate\Http\ApiRequestHandler;
use PdfGate\Http\CurlHttpTransport;
use PdfGate\Http\HttpTransportInterface;

/**
 * PDFGate API client.
 *
 * @phpstan-import-type GeneratePdfRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type UploadFileRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type FlattenPdfRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type CompressPdfRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type ProtectPdfRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type WatermarkPdfRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type ExtractPdfFormDataRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type ListDocumentsQueryPayload from \PdfGate\Type\Types
 * @phpstan-import-type GetDocumentQueryPayload from \PdfGate\Type\Types
 * @phpstan-import-type CreateEnvelopeRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type ListEnvelopesQueryPayload from \PdfGate\Type\Types
 * @phpstan-import-type CreateEmbedLinkRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type ChangeEnvelopeRecipientRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type CreateRecipientRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type ListRecipientsQueryPayload from \PdfGate\Type\Types
 * @phpstan-import-type UpdateRecipientRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type AddFormFieldsRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type CreateWebhookRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type ListWebhooksQueryPayload from \PdfGate\Type\Types
 * @phpstan-import-type CreateBrandingRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type ListBrandingsQueryPayload from \PdfGate\Type\Types
 * @phpstan-import-type UpdateBrandingRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type CreateSigningTemplateRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type ListSigningTemplatesQueryPayload from \PdfGate\Type\Types
 * @phpstan-import-type UpdateSigningTemplateRequestPayload from \PdfGate\Type\Types
 * @phpstan-import-type CreateSigningTemplateEnvelopeRequestPayload from \PdfGate\Type\Types
 */
class PdfGateClient
{
    private const PROD_BASE_URL = 'https://api.pdfgate.com';
    private const SANDBOX_BASE_URL = 'https://api-sandbox.pdfgate.com';

    /** @var ApiRequestHandler */
    private $requestHandler;

    /**
     * @param string $apiKey PDFGate API key.
     */
    public function __construct(string $apiKey)
    {
        $this->requestHandler = $this->createRequestHandler($apiKey, new CurlHttpTransport());
    }

    /**
     * @internal Intended only for tests and SDK-internal wiring.
     *
     * @param string $apiKey PDFGate API key.
     * @param HttpTransportInterface $transport Custom HTTP transport.
     */
    public static function createWithTransport(string $apiKey, HttpTransportInterface $transport): self
    {
        $client = new self($apiKey);
        $client->requestHandler = $client->createRequestHandler($apiKey, $transport);

        return $client;
    }

    private function createRequestHandler(string $apiKey, HttpTransportInterface $transport): ApiRequestHandler
    {
        if (trim($apiKey) === '') {
            throw new InvalidConfigurationException('API key cannot be empty.');
        }

        return new ApiRequestHandler(
            $this->resolveBaseUrl($apiKey),
            $apiKey,
            $transport
        );
    }

    /**
     * Generates a PDF from HTML or URL.
     *
     * @param GeneratePdfRequestPayload $request Generate PDF request payload.
     * @return PdfGateDocumentMetadata
     */
    public function generatePdf(array $request): PdfGateDocumentMetadata
    {
        $request['jsonResponse'] = true;

        $response = $this->requestHandler->postJson('/v1/generate/pdf', $request, array(), array('metadata'));

        return PdfGateDocumentMetadata::fromArray($response);
    }

    /**
     * Uploads a raw PDF file or URL source.
     *
     * @param UploadFileRequestPayload $request Upload request payload.
     * @return PdfGateDocumentMetadata
     */
    public function uploadFile(array $request): PdfGateDocumentMetadata
    {
        if (isset($request['file'])) {
            unset($request['url']);
            $response = $this->requestHandler->postMultipart('/upload', $request);

            return PdfGateDocumentMetadata::fromArray($response);
        }

        $response = $this->requestHandler->postJson('/upload', $request, array(), array('metadata'));

        return PdfGateDocumentMetadata::fromArray($response);
    }

    /**
     * Flattens an existing PDF document.
     *
     * @param FlattenPdfRequestPayload $request Flatten PDF request payload.
     * @return PdfGateDocumentMetadata
     */
    public function flattenPdf(array $request): PdfGateDocumentMetadata
    {
        $request['jsonResponse'] = true;

        $response = $this->requestHandler->postJson('/forms/flatten', $request, array(), array('metadata'));

        return PdfGateDocumentMetadata::fromArray($response);
    }

    /**
     * Adds interactive form fields to an existing PDF document.
     *
     * @param AddFormFieldsRequestPayload $request Add form fields request payload.
     * @return PdfGateDocumentMetadata
     */
    public function addFormFields(array $request): PdfGateDocumentMetadata
    {
        $request['jsonResponse'] = true;

        $response = $this->requestHandler->postJson('/forms/fields', $request, array(), array('metadata'));

        return PdfGateDocumentMetadata::fromArray($response);
    }

    /**
     * Compresses an existing PDF document.
     *
     * @param CompressPdfRequestPayload $request Compress PDF request payload.
     * @return PdfGateDocumentMetadata
     */
    public function compressPdf(array $request): PdfGateDocumentMetadata
    {
        $request['jsonResponse'] = true;

        $response = $this->requestHandler->postJson('/compress/pdf', $request, array(), array('metadata'));

        return PdfGateDocumentMetadata::fromArray($response);
    }

    /**
     * Protects an existing PDF document with encryption and permission restrictions.
     *
     * @param ProtectPdfRequestPayload $request Protect PDF request payload.
     * @return PdfGateDocumentMetadata
     */
    public function protectPdf(array $request): PdfGateDocumentMetadata
    {
        $request['jsonResponse'] = true;

        $response = $this->requestHandler->postJson('/protect/pdf', $request, array(), array('metadata'));

        return PdfGateDocumentMetadata::fromArray($response);
    }

    /**
     * Adds a text or image watermark to an existing PDF document.
     *
     * @param WatermarkPdfRequestPayload $request Watermark PDF request payload.
     * @return PdfGateDocumentMetadata
     */
    public function watermarkPdf(array $request): PdfGateDocumentMetadata
    {
        $request['jsonResponse'] = true;

        $response = $this->requestHandler->postMultipart('/watermark/pdf', $request);

        return PdfGateDocumentMetadata::fromArray($response);
    }

    /**
     * Extracts PDF form fields and values for an existing document.
     *
     * @param ExtractPdfFormDataRequestPayload $request Extract PDF form data request payload.
     * @return array<string,mixed>
     */
    public function extractPdfFormData(array $request): array
    {
        return $this->requestHandler->postJson('/forms/extract-data', $request);
    }

    /**
     * Lists the documents of the account, newest first.
     *
     * The list comes one page at a time. limit is the number of documents on
     * a page, from 1 to 100, and defaults to 10. When hasMore() is true, send
     * the ID of the last document as startingAfter to get the next page.
     * Every filter is an exact match, and a document must match all the
     * filters you send. type and status take several values, and a document
     * with any of them matches. A date is a DateTimeInterface or an ISO 8601
     * string. metadata matches top-level keys of the metadata.
     *
     * The documents are returned without a file URL. Use getDocument() to
     * get a link to the file of a document.
     *
     * @see https://pdfgate.com/documentation/document/list-documents
     *
     * @param ListDocumentsQueryPayload $query Optional paging and filters.
     * @return ListDocumentsResponse
     */
    public function listDocuments(array $query = array()): ListDocumentsResponse
    {
        $response = $this->requestHandler->getJson('/documents', $this->buildListQuery($query));

        return ListDocumentsResponse::fromArray($response);
    }

    /**
     * Retrieves metadata and file details for an existing document.
     *
     * @param string $documentId Existing document ID.
     * @param GetDocumentQueryPayload $query Optional get-document query options.
     * @return PdfGateDocumentMetadata
     */
    public function getDocument(string $documentId, array $query = array()): PdfGateDocumentMetadata
    {
        $response = $this->requestHandler->getJson(
            '/document/' . rawurlencode($documentId),
            $query
        );

        return PdfGateDocumentMetadata::fromArray($response);
    }

    /**
     * Permanently deletes a stored document.
     *
     * A document referenced by a draft or in-progress envelope cannot be deleted
     * until those envelopes are completed or expired.
     *
     * @param string $documentId Existing document ID.
     */
    public function deleteDocument(string $documentId): void
    {
        if (trim($documentId) === '') {
            throw new InvalidArgumentException('Document ID cannot be empty.');
        }

        $this->requestHandler->delete('/document/' . rawurlencode($documentId));
    }

    /**
     * Creates a signing envelope from existing source documents.
     *
     * Each recipient is given either as email and name or as the recipientId
     * of a stored recipient. Recipients marked embedded sign inside your own
     * application via createEmbedLink() and receive no emails from PDFGate.
     *
     * signingOrder is the signing order of the recipient, starting from 1.
     * Recipients sign one after another in this order and a recipient is
     * activated once everyone with a lower value has signed. Recipients with
     * the same value can sign in parallel. Provide it for every recipient of a
     * document or for none. Omitted, all recipients can sign immediately.
     *
     * autoSign applies the stored signature of the referenced recipient on
     * their behalf when their turn to sign comes, with no signing session or
     * email. Requires recipientId pointing to a recipient with an active stored
     * signature (see requestRecipientSignature()) and cannot be combined with
     * embedded. Every required field of the recipient must already have a
     * value before the document is sent, except signature and auto-filled date
     * fields. If the stored signature is removed before the turn comes, a
     * signing link is emailed instead. The audit log records the automatic
     * signature with the enrolment details.
     *
     * sendSignedCopy controls whether the recipient is emailed the signed
     * document when the document completes. Defaults to true for recipients
     * who sign through the emailed signing link and false for embedded and
     * automatic signing recipients.
     *
     * brandingId is the branding the envelope uses (see createBranding()).
     * Left out, the envelope uses the default branding of the account. Pass
     * null to create an envelope with no branding.
     *
     * requestSubject and requestNote set the subject and the message of the
     * signature request email, on the envelope for every recipient or on a
     * recipient for that recipient only. A value on a recipient overrides the
     * envelope's value and the default subject or text. requestSubject is one
     * line of up to 200 characters and requestNote is plain text of up to
     * 2,000 characters that keeps its line breaks. The placeholders
     * {{documentName}}, {{recipientName}} and {{requesterName}} are replaced
     * when the email is sent and any other placeholder is refused.
     *
     * viewers are up to 10 people who do not sign, each given as email and
     * name. Each viewer gets an email when a document of the envelope is
     * completed, with a link to the signed documents and their audit logs. A
     * viewer cannot be a recipient of the envelope and viewers cannot be
     * changed after the envelope is created.
     *
     * @param CreateEnvelopeRequestPayload $request Create envelope request payload.
     * @return PdfGateEnvelope
     */
    public function createEnvelope(array $request): PdfGateEnvelope
    {
        $response = $this->requestHandler->postJson('/envelope', $request, array('brandingId'), array('metadata'));

        return $this->buildEnvelopeResponse($response);
    }

    /**
     * Sends an existing envelope to all configured recipients.
     *
     * Embedded recipients receive no email; create their signing links with
     * createEmbedLink() after sending. On documents with a signingOrder only
     * the first recipients are emailed; later recipients are activated as
     * earlier ones sign.
     *
     * @param string $envelopeId Existing envelope ID.
     * @return PdfGateEnvelope
     */
    public function sendEnvelope(string $envelopeId): PdfGateEnvelope
    {
        if (trim($envelopeId) === '') {
            throw new InvalidArgumentException('Envelope ID cannot be empty.');
        }

        $response = $this->requestHandler->postJson(
            '/envelope/' . rawurlencode($envelopeId) . '/send',
            array()
        );

        return $this->buildEnvelopeResponse($response);
    }

    /**
     * Lists the envelopes of the account, newest first.
     *
     * The list comes one page at a time. limit is the number of envelopes on
     * a page, from 1 to 100, and defaults to 10. When hasMore() is true, send
     * the ID of the last envelope as startingAfter to get the next page.
     * Every filter is an exact match, and an envelope must match all the
     * filters you send. status takes several EnvelopeStatus values, and an
     * envelope with any of them matches. source is one of the EnvelopeSource
     * constants. A date is a DateTimeInterface or an ISO 8601 string.
     * metadata matches top-level keys of the metadata.
     *
     * Draft envelopes are returned only when status asks for them. The
     * fields of a recipient carry their name and type only. Use
     * getEnvelope() to read their values.
     *
     * @see https://pdfgate.com/documentation/envelope/list
     *
     * @param ListEnvelopesQueryPayload $query Optional paging and filters.
     * @return ListEnvelopesResponse
     */
    public function listEnvelopes(array $query = array()): ListEnvelopesResponse
    {
        $response = $this->requestHandler->getJson('/envelopes', $this->buildListQuery($query));

        return ListEnvelopesResponse::fromArray($response);
    }

    /**
     * Retrieves the current state of an existing envelope.
     *
     * @param string $envelopeId Existing envelope ID.
     * @return PdfGateEnvelope
     */
    public function getEnvelope(string $envelopeId): PdfGateEnvelope
    {
        if (trim($envelopeId) === '') {
            throw new InvalidArgumentException('Envelope ID cannot be empty.');
        }

        $response = $this->requestHandler->getJson(
            '/envelope/' . rawurlencode($envelopeId)
        );

        return $this->buildEnvelopeResponse($response);
    }

    /**
     * Voids (cancels) an envelope in created or in_progress status.
     *
     * Recipients who have not signed yet are notified by email and their
     * signing links stop working; documents already signed by all recipients
     * are not affected. The optional reason (max 500 characters) is visible to
     * recipients: it is included in the cancellation email. This action cannot
     * be undone.
     *
     * @param string $envelopeId Existing envelope ID.
     * @param string|null $reason Optional reason, visible to recipients.
     * @return PdfGateEnvelope
     */
    public function voidEnvelope(string $envelopeId, ?string $reason = null): PdfGateEnvelope
    {
        if (trim($envelopeId) === '') {
            throw new InvalidArgumentException('Envelope ID cannot be empty.');
        }

        $body = array();
        if ($reason !== null && trim($reason) !== '') {
            $body['reason'] = $reason;
        }

        $response = $this->requestHandler->postJson(
            '/envelope/' . rawurlencode($envelopeId) . '/void',
            $body
        );

        return $this->buildEnvelopeResponse($response);
    }

    /**
     * Permanently deletes an envelope and the files it produced.
     *
     * The signed documents and audit logs are removed from storage, recipient
     * data is anonymized, and recipients lose access. Source documents are not
     * deleted. Only envelopes in draft, completed, expired, or voided status
     * can be deleted; void an active envelope first. This action cannot be
     * undone.
     *
     * @param string $envelopeId Existing envelope ID.
     */
    public function deleteEnvelope(string $envelopeId): void
    {
        if (trim($envelopeId) === '') {
            throw new InvalidArgumentException('Envelope ID cannot be empty.');
        }

        $this->requestHandler->delete('/envelope/' . rawurlencode($envelopeId));
    }

    /**
     * Creates a short-lived signing link for an embedded recipient.
     *
     * Render the returned URL in an iframe inside your application. The
     * envelope must be in in_progress status and the link expires after 10
     * minutes, so create it when the signer is ready (one link per signing
     * session). When the session ends the iframe redirects to returnUrl with
     * event (signing_complete, voided, expired or not_found), envelopeId,
     * documentId and recipientId appended as query parameters; existing
     * returnUrl query parameters are preserved. On documents with a
     * signingOrder the link can only be created once it is the recipient's
     * turn (the API returns an error before that); the
     * envelope.recipient.activated webhook signals that moment.
     *
     * @param string $envelopeId Existing envelope ID.
     * @param CreateEmbedLinkRequestPayload $request Create embed link request payload.
     * @return EmbedLinkResponse
     */
    public function createEmbedLink(string $envelopeId, array $request): EmbedLinkResponse
    {
        if (trim($envelopeId) === '') {
            throw new InvalidArgumentException('Envelope ID cannot be empty.');
        }

        $response = $this->requestHandler->postJson(
            '/envelope/' . rawurlencode($envelopeId) . '/embed-link',
            $request
        );

        return EmbedLinkResponse::fromArray($response);
    }

    /**
     * Replaces an envelope recipient who has not signed with another
     * recipient.
     *
     * The envelope must be in created or in_progress status. A recipient who
     * has signed a document cannot be changed on that document. The new
     * recipient is an existing recipient and must be different from
     * recipientId, so create a new person with createRecipient() first. The
     * new recipient keeps the role, fields and signing order of the previous
     * one. documentIds holds the sourceDocumentId of each document to change.
     * Without documentIds the change applies to every document of the
     * envelope that the recipient has not signed. The change applies to all
     * of the documents or to none.
     *
     * An embedded recipient stays embedded. Embed links created before the
     * change stop working, so always create a new one with createEmbedLink()
     * and the recipientId of the new recipient. Each changed document
     * triggers the envelope.recipient.changed webhook event.
     *
     * @param string $envelopeId Existing envelope ID.
     * @param ChangeEnvelopeRecipientRequestPayload $request Change envelope recipient request payload.
     * @return PdfGateEnvelope
     */
    public function changeEnvelopeRecipient(string $envelopeId, array $request): PdfGateEnvelope
    {
        if (trim($envelopeId) === '') {
            throw new InvalidArgumentException('Envelope ID cannot be empty.');
        }

        $response = $this->requestHandler->postJson(
            '/envelope/' . rawurlencode($envelopeId) . '/change-recipient',
            $request
        );

        return $this->buildEnvelopeResponse($response);
    }

    /**
     * Stores a recipient so envelopes can reference them by recipientId.
     *
     * The email is stored lowercased and cannot be changed later. Emails are
     * not unique; every call creates a new recipient, so list existing
     * recipients first when reuse is intended.
     *
     * @param CreateRecipientRequestPayload $request Create recipient request payload.
     * @return PdfGateRecipient
     */
    public function createRecipient(array $request): PdfGateRecipient
    {
        $response = $this->requestHandler->postJson('/recipient', $request, array(), array('metadata'));

        return PdfGateRecipient::fromArray($response);
    }

    /**
     * Lists the recipients stored in the account, newest first.
     *
     * The list comes one page at a time. limit is the number of recipients
     * on a page, from 1 to 100, and defaults to 10. When hasMore() is true,
     * send the ID of the last recipient as startingAfter to get the next
     * page. Every filter is an exact match, and a recipient must match all
     * the filters you send. email matches in any letter case, and the same
     * email may map to several recipients. signatureStatus takes several
     * StoredSignatureStatus values, and a recipient with any of them
     * matches. A date is a DateTimeInterface or an ISO 8601 string. metadata
     * matches top-level keys of the metadata.
     *
     * The image of a stored signature is not returned. Use getRecipient()
     * to read it.
     *
     * @see https://pdfgate.com/documentation/recipient/list
     *
     * @param ListRecipientsQueryPayload $query Optional paging and filters.
     * @return ListRecipientsResponse
     */
    public function listRecipients(array $query = array()): ListRecipientsResponse
    {
        $response = $this->requestHandler->getJson('/recipients', $this->buildListQuery($query));

        return ListRecipientsResponse::fromArray($response);
    }

    /**
     * Retrieves a stored recipient by ID.
     *
     * @param string $recipientId Existing recipient ID.
     * @return PdfGateRecipient
     */
    public function getRecipient(string $recipientId): PdfGateRecipient
    {
        if (trim($recipientId) === '') {
            throw new InvalidArgumentException('Recipient ID cannot be empty.');
        }

        $response = $this->requestHandler->getJson(
            '/recipient/' . rawurlencode($recipientId)
        );

        return PdfGateRecipient::fromArray($response);
    }

    /**
     * Updates a stored recipient's name or metadata.
     *
     * The email cannot be changed. Existing envelopes are not affected; they
     * keep the recipient name they were created with.
     *
     * @param string $recipientId Existing recipient ID.
     * @param UpdateRecipientRequestPayload $request Update recipient request payload.
     * @return PdfGateRecipient
     */
    public function updateRecipient(string $recipientId, array $request): PdfGateRecipient
    {
        if (trim($recipientId) === '') {
            throw new InvalidArgumentException('Recipient ID cannot be empty.');
        }

        $response = $this->requestHandler->patchJson(
            '/recipient/' . rawurlencode($recipientId),
            $request,
            array(),
            array('metadata')
        );

        return PdfGateRecipient::fromArray($response);
    }

    /**
     * Deletes a stored recipient.
     *
     * The record is kept with its personal data removed, so later reads
     * return 404 and a new envelope to the same address creates a fresh
     * recipient. Envelopes already sent are not affected. A recipient with an
     * active stored signature or a pending enrolment cannot be deleted: call
     * removeRecipientSignature() first.
     *
     * @param string $recipientId Existing recipient ID.
     */
    public function deleteRecipient(string $recipientId): void
    {
        if (trim($recipientId) === '') {
            throw new InvalidArgumentException('Recipient ID cannot be empty.');
        }

        $this->requestHandler->delete('/recipient/' . rawurlencode($recipientId));
    }

    /**
     * Automatic signing: emails the recipient a link to store a reusable
     * signature.
     *
     * The recipient verifies their email with a one-time code, accepts the
     * authorization text and types, draws or uploads their signature. The link
     * is valid for 7 days; calling this again replaces a pending request. Once
     * the enrolment is complete the recipient.signature.enrolled webhook fires
     * and envelopes can set autoSign on this recipient. Rejected when the
     * recipient has no email or already has an active stored signature.
     *
     * @param string $recipientId Existing recipient ID.
     * @return PdfGateRecipient The recipient with signature status pending.
     */
    public function requestRecipientSignature(string $recipientId): PdfGateRecipient
    {
        if (trim($recipientId) === '') {
            throw new InvalidArgumentException('Recipient ID cannot be empty.');
        }

        $response = $this->requestHandler->postJson(
            '/recipient/' . rawurlencode($recipientId) . '/signature/request',
            array()
        );

        return PdfGateRecipient::fromArray($response);
    }

    /**
     * Automatic signing: removes the stored signature of a recipient, or
     * cancels a pending enrolment.
     *
     * Envelopes already waiting on an automatic signature fall back to a
     * signing link emailed to the recipient. Removing an active signature
     * fires the recipient.signature.revoked webhook. Idempotent: a recipient
     * without a stored signature is returned unchanged.
     *
     * @param string $recipientId Existing recipient ID.
     * @return PdfGateRecipient
     */
    public function removeRecipientSignature(string $recipientId): PdfGateRecipient
    {
        if (trim($recipientId) === '') {
            throw new InvalidArgumentException('Recipient ID cannot be empty.');
        }

        $response = $this->requestHandler->deleteJson(
            '/recipient/' . rawurlencode($recipientId) . '/signature'
        );

        return PdfGateRecipient::fromArray($response);
    }

    /**
     * Retrieves a generated PDF file as a readable stream resource.
     *
     * @param string $documentId Generated document identifier.
     * @return resource
     */
    public function getFile(string $documentId)
    {
        if (trim($documentId) === '') {
            throw new InvalidArgumentException('Document ID cannot be empty.');
        }

        $body = $this->requestHandler->getBinary('/file/' . rawurlencode($documentId));
        $stream = fopen('php://temp', 'w+b');

        if ($stream === false) {
            throw new TransportException('Failed to initialize in-memory stream for file download.');
        }

        if (fwrite($stream, $body) === false) {
            fclose($stream);
            throw new TransportException('Failed to write downloaded file into stream.');
        }

        rewind($stream);

        return $stream;
    }

    /**
     * Registers a webhook endpoint to receive PDFGate event notifications.
     *
     * The response includes a secret (returned only once, at creation time) used to
     * verify webhook payloads via the webhook signature verifier.
     *
     * @param CreateWebhookRequestPayload $request Create webhook request payload.
     * @return WebhookResponse
     */
    public function createWebhook(array $request): WebhookResponse
    {
        $response = $this->requestHandler->postJson('/webhook', $request);

        return WebhookResponse::fromArray($response);
    }

    /**
     * Lists the webhooks of the account, newest first.
     *
     * The list comes one page at a time. limit is the number of webhooks on
     * a page, from 1 to 100, and defaults to 10. When hasMore() is true, send
     * the ID of the last webhook as startingAfter to get the next page.
     * Every filter is an exact match, and a webhook must match all the
     * filters you send. status takes several WebhookStatus values and
     * eventType several WebhookEventType values, and a webhook with any of
     * them matches. A date is a DateTimeInterface or an ISO 8601 string.
     *
     * The secret of a webhook is not returned.
     *
     * @see https://pdfgate.com/documentation/webhook/list
     *
     * @param ListWebhooksQueryPayload $query Optional paging and filters.
     * @return ListWebhooksResponse
     */
    public function listWebhooks(array $query = array()): ListWebhooksResponse
    {
        $response = $this->requestHandler->getJson('/webhooks', $this->buildListQuery($query));

        return ListWebhooksResponse::fromArray($response);
    }

    /**
     * Retrieves a registered webhook by ID.
     *
     * The secret is not returned by this endpoint (only at creation time).
     *
     * @param string $webhookId Existing webhook ID.
     * @return WebhookResponse
     */
    public function getWebhook(string $webhookId): WebhookResponse
    {
        if (trim($webhookId) === '') {
            throw new InvalidArgumentException('Webhook ID cannot be empty.');
        }

        $response = $this->requestHandler->getJson('/webhook/' . rawurlencode($webhookId));

        return WebhookResponse::fromArray($response);
    }

    /**
     * Deletes a registered webhook.
     *
     * @param string $webhookId Existing webhook ID.
     */
    public function deleteWebhook(string $webhookId): void
    {
        if (trim($webhookId) === '') {
            throw new InvalidArgumentException('Webhook ID cannot be empty.');
        }

        $this->requestHandler->delete('/webhook/' . rawurlencode($webhookId));
    }

    /**
     * Creates a branding: a logo and an optional colour shown in the signing
     * emails, on the signing page and in the audit log of an envelope, in
     * place of the PDFGate logo and colours.
     *
     * The logo is a PNG or JPG file of 200 KB or less, with a width and a
     * height of up to 2000 pixels each. primaryColor is a hex value such as
     * #0055d4 and must be dark enough for white text. isDefault makes this
     * the branding of every envelope created without a brandingId.
     *
     * @param CreateBrandingRequestPayload $request Create branding request payload.
     * @return PdfGateBranding
     */
    public function createBranding(array $request): PdfGateBranding
    {
        $response = $this->requestHandler->postMultipart(
            '/branding',
            $this->buildBrandingMultipartPayload($request)
        );

        return PdfGateBranding::fromArray($response);
    }

    /**
     * Lists the brandings of the account, newest first.
     *
     * The list comes one page at a time. limit is the number of brandings on
     * a page, from 1 to 100, and defaults to 10. When hasMore() is true, send
     * the ID of the last branding as startingAfter to get the next page.
     * Every filter is an exact match, and a branding must match all the
     * filters you send. isDefault true returns the default branding and
     * false the other brandings. A date is a DateTimeInterface or an ISO
     * 8601 string. metadata matches top-level keys of the metadata.
     *
     * @see https://pdfgate.com/documentation/branding/list
     *
     * @param ListBrandingsQueryPayload $query Optional paging and filters.
     * @return ListBrandingsResponse
     */
    public function listBrandings(array $query = array()): ListBrandingsResponse
    {
        $response = $this->requestHandler->getJson('/brandings', $this->buildListQuery($query));

        return ListBrandingsResponse::fromArray($response);
    }

    /**
     * Retrieves a branding by ID.
     *
     * @param string $brandingId Existing branding ID.
     * @return PdfGateBranding
     */
    public function getBranding(string $brandingId): PdfGateBranding
    {
        if (trim($brandingId) === '') {
            throw new InvalidArgumentException('Branding ID cannot be empty.');
        }

        $response = $this->requestHandler->getJson(
            '/branding/' . rawurlencode($brandingId)
        );

        return PdfGateBranding::fromArray($response);
    }

    /**
     * Updates a branding. Only the fields given change.
     *
     * Pass a new logo to replace the image. A primaryColor of null removes
     * the colour. A given metadata replaces the stored metadata as a whole.
     * isDefault true makes this the default branding in place of the
     * previous one and false removes the mark.
     *
     * A change applies to every envelope that uses the branding, including
     * envelopes that were already sent. The address of a replaced logo keeps
     * working. The ending of logoUrl follows the file type, so it changes
     * when a PNG is replaced with a JPG. The new image can take up to 10
     * minutes to appear.
     *
     * @param string $brandingId Existing branding ID.
     * @param UpdateBrandingRequestPayload $request Update branding request payload.
     * @return PdfGateBranding
     */
    public function updateBranding(string $brandingId, array $request): PdfGateBranding
    {
        if (trim($brandingId) === '') {
            throw new InvalidArgumentException('Branding ID cannot be empty.');
        }

        $path = '/branding/' . rawurlencode($brandingId);

        if (isset($request['logo'])) {
            // A multipart body has no null, so an empty value removes the colour.
            if (array_key_exists('primaryColor', $request) && $request['primaryColor'] === null) {
                $request['primaryColor'] = '';
            }

            $response = $this->requestHandler->patchMultipart(
                $path,
                $this->buildBrandingMultipartPayload($request)
            );

            return PdfGateBranding::fromArray($response);
        }

        $response = $this->requestHandler->patchJson($path, $request, array('primaryColor'), array('metadata'));

        return PdfGateBranding::fromArray($response);
    }

    /**
     * Deletes a branding.
     *
     * Envelopes that used it show the PDFGate logo and colours again.
     *
     * @param string $brandingId Existing branding ID.
     */
    public function deleteBranding(string $brandingId): void
    {
        if (trim($brandingId) === '') {
            throw new InvalidArgumentException('Branding ID cannot be empty.');
        }

        $this->requestHandler->delete('/branding/' . rawurlencode($brandingId));
    }

    /**
     * Creates a signing template from stored documents with fillable fields.
     *
     * A signing template holds one or more documents with their fields and
     * roles, and is sent for signing more than once. The template gets its
     * own copy of each source document, so a later change or deletion of a
     * source document does not change the template. The roles of a template
     * document come from the role of its fields. A document whose fields
     * have no role gets one role named "Recipient 1".
     *
     * @param CreateSigningTemplateRequestPayload $request Create signing template request payload.
     * @return PdfGateSigningTemplate
     */
    public function createSigningTemplate(array $request): PdfGateSigningTemplate
    {
        $response = $this->requestHandler->postJson('/signing-template', $request, array(), array('metadata'));

        return PdfGateSigningTemplate::fromArray($response);
    }

    /**
     * Lists the signing templates of the account, newest first.
     *
     * The list comes one page at a time. limit is the number of signing
     * templates on a page, from 1 to 100, and defaults to 10. When hasMore()
     * is true, send the ID of the last signing template as startingAfter to
     * get the next page. Every filter is an exact match, and a signing
     * template must match all the filters you send. A date is a
     * DateTimeInterface or an ISO 8601 string. metadata matches top-level
     * keys of the metadata. Signing templates built in the dashboard are
     * returned too.
     *
     * @see https://pdfgate.com/documentation/signing-template/list
     *
     * @param ListSigningTemplatesQueryPayload $query Optional paging and filters.
     * @return ListSigningTemplatesResponse
     */
    public function listSigningTemplates(array $query = array()): ListSigningTemplatesResponse
    {
        $response = $this->requestHandler->getJson('/signing-templates', $this->buildListQuery($query));

        return ListSigningTemplatesResponse::fromArray($response);
    }

    /**
     * Retrieves a signing template by ID, with its documents, the roles of
     * each document and the fields of each role.
     *
     * @param string $signingTemplateId Existing signing template ID.
     * @return PdfGateSigningTemplate
     */
    public function getSigningTemplate(string $signingTemplateId): PdfGateSigningTemplate
    {
        if (trim($signingTemplateId) === '') {
            throw new InvalidArgumentException('Signing template ID cannot be empty.');
        }

        $response = $this->requestHandler->getJson(
            '/signing-template/' . rawurlencode($signingTemplateId)
        );

        return PdfGateSigningTemplate::fromArray($response);
    }

    /**
     * Updates a signing template. Only the fields given change, and at least
     * one of name, metadata and documents is needed.
     *
     * A given metadata replaces the stored metadata as a whole. documents
     * replaces every document of the template with new copies, and each new
     * document gets a new documentId. Envelopes created before the update
     * keep their own documents and their template version.
     *
     * @param string $signingTemplateId Existing signing template ID.
     * @param UpdateSigningTemplateRequestPayload $request Update signing template request payload.
     * @return PdfGateSigningTemplate
     */
    public function updateSigningTemplate(string $signingTemplateId, array $request): PdfGateSigningTemplate
    {
        if (trim($signingTemplateId) === '') {
            throw new InvalidArgumentException('Signing template ID cannot be empty.');
        }

        $response = $this->requestHandler->patchJson(
            '/signing-template/' . rawurlencode($signingTemplateId),
            $request,
            array(),
            array('metadata')
        );

        return PdfGateSigningTemplate::fromArray($response);
    }

    /**
     * Deletes a signing template and the files of its documents.
     *
     * Envelopes created from the template are not affected. Each one has its
     * own copy of the documents and keeps the ID and the version of the
     * template.
     *
     * @param string $signingTemplateId Existing signing template ID.
     */
    public function deleteSigningTemplate(string $signingTemplateId): void
    {
        if (trim($signingTemplateId) === '') {
            throw new InvalidArgumentException('Signing template ID cannot be empty.');
        }

        $this->requestHandler->delete('/signing-template/' . rawurlencode($signingTemplateId));
    }

    /**
     * Creates an envelope from a signing template.
     *
     * The request payload is the one of createEnvelope() with one
     * difference. A document is named with the documentId it has in the
     * template, in place of a sourceDocumentId, and its name is optional and
     * defaults to the name it has in the template. The request must include
     * every document of the template, each one once. Every recipient needs a
     * role of that document, and every role needs exactly one recipient. Use
     * getSigningTemplate() to read the documents and the roles.
     *
     * The envelope gets its own copy of every document and is created in the
     * created status. Call sendEnvelope() to send it. The returned envelope
     * carries getTemplate(), with the ID of the template and the version it
     * had when the envelope was created.
     *
     * @param string $signingTemplateId Existing signing template ID.
     * @param CreateSigningTemplateEnvelopeRequestPayload $request Create signing template envelope request payload.
     * @return PdfGateEnvelope
     */
    public function createSigningTemplateEnvelope(string $signingTemplateId, array $request): PdfGateEnvelope
    {
        if (trim($signingTemplateId) === '') {
            throw new InvalidArgumentException('Signing template ID cannot be empty.');
        }

        $response = $this->requestHandler->postJson(
            '/signing-template/' . rawurlencode($signingTemplateId) . '/envelope',
            $request,
            array('brandingId'),
            array('metadata')
        );

        return $this->buildEnvelopeResponse($response);
    }

    /**
     * Prepares a branding payload for a multipart/form-data request: the
     * metadata is sent as JSON text.
     *
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     */
    private function buildBrandingMultipartPayload(array $request): array
    {
        if (isset($request['metadata']) && is_array($request['metadata'])) {
            $metadata = $request['metadata'] === array() ? '{}' : json_encode($request['metadata']);

            if ($metadata === false) {
                throw new InvalidArgumentException('Branding metadata cannot be encoded as JSON.');
            }

            $request['metadata'] = $metadata;
        }

        return $request;
    }

    /**
     * Builds the query of a list request. A filter with several values is
     * sent as a comma list, a date as an ISO 8601 string, a boolean as true
     * or false and the metadata filter as metadata[key]=value, with its keys
     * as they were given. A parameter that is null or an empty list is left
     * out.
     *
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    private function buildListQuery(array $params): array
    {
        $query = array();

        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }

            if ($key === 'metadata' && is_array($value)) {
                $metadata = array();
                foreach ($value as $name => $item) {
                    if ($item !== null) {
                        $metadata[$name] = $this->listQueryValue($item);
                    }
                }

                if ($metadata !== array()) {
                    $query[$key] = $metadata;
                }

                continue;
            }

            if (is_array($value)) {
                if ($value !== array()) {
                    $query[$key] = implode(',', array_map(array($this, 'listQueryValue'), $value));
                }

                continue;
            }

            $query[$key] = $this->listQueryValue($value);
        }

        return $query;
    }

    /**
     * Turns one value of a list parameter into the text sent to the API. A
     * DateTimeInterface is sent in UTC and a string is sent as given.
     *
     * @param mixed $value
     */
    private function listQueryValue($value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if ($value instanceof \DateTimeInterface) {
            $date = $value instanceof \DateTimeImmutable
                ? $value
                : new \DateTimeImmutable($value->format('Y-m-d\TH:i:s.uP'));

            return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
        }

        if (is_string($value) || is_int($value) || is_float($value)) {
            return (string) $value;
        }

        throw new InvalidArgumentException('A list parameter must be a string, a number, a boolean, a date or an array of them.');
    }

    private function resolveBaseUrl(string $apiKey): string
    {
        if (strpos($apiKey, 'live_') === 0) {
            return self::PROD_BASE_URL;
        }

        if (strpos($apiKey, 'test_') === 0) {
            return self::SANDBOX_BASE_URL;
        }

        throw new InvalidConfigurationException('API key must start with "live_" or "test_".');
    }

    /**
     * @param array<string,mixed> $response
     */
    private function buildEnvelopeResponse(array $response): PdfGateEnvelope
    {
        return PdfGateEnvelope::fromArray($response);
    }
}
