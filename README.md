# PDFGate SDK for PHP

Official PHP SDK for the PDFGate HTTP API.

[![CI](https://github.com/pdfgate/pdfgate-sdk-php/actions/workflows/ci.yml/badge.svg)](https://github.com/pdfgate/pdfgate-sdk-php/actions/workflows/ci.yml)
[![Release](https://github.com/pdfgate/pdfgate-sdk-php/actions/workflows/release.yml/badge.svg)](https://github.com/pdfgate/pdfgate-sdk-php/actions/workflows/release.yml)

PDFGate lets you generate, process, and secure PDFs via a simple API:

- HTML or URL to PDF
- Fillable forms and adding form fields
- Create signing envelopes from source documents
- Embedded signing inside your own application
- Store and reuse recipients across envelopes
- Automatic signing with a recipient's stored signature
- Your own logo and colour, email subject and message, and viewers on envelopes
- Flatten (all or specific fields), compress, watermark, protect PDFs
- Extract PDF form data
- Delete stored documents
- Manage and verify webhooks

🚀 SDK Documentation: https://pdfgate.github.io/pdfgate-sdk-php<br>
🧭 API Reference: https://pdfgate.github.io/pdfgate-sdk-php/api/<br>
📘 API Documentation: https://pdfgate.com/documentation<br>
🔑 Dashboard & API keys: https://dashboard.pdfgate.com


## Requirements

- PHP `7.4+`
- `ext-curl`
- `ext-json`

## Installation

```bash
composer require pdfgate/pdfgate-sdk-php
```

## Quick Start

```php
<?php

use PdfGate\PdfGateClient;

$client = new PdfGateClient('live_your_api_key');

$generated = $client->generatePdf([
    'url' => 'https://example.com',
    'pageSizeType' => 'a4',
    'preSignedUrlExpiresIn' => 1200
]);

echo $generated->getFileUrl();
```

## Usage Examples

### Generate PDF

```php
$client->generatePdf([
    'html' => '<h1>Hello</h1>',
    'pageSizeType' => 'a4',
    'metadata' => ['source' => 'sdk'],
]);
```

### Upload PDF

```php
$client->uploadFile([
    'file' => new \CURLFile('/absolute/path/source.pdf', 'application/pdf', 'source.pdf'),
    'preSignedUrlExpiresIn' => 1200,
]);
```

### Create Envelope

Each recipient is given either as `email` and `name` or as the `recipientId` of a stored recipient (see [Manage Recipients](#manage-recipients)). Recipients marked `embedded` receive no email and get their signing links via `createEmbedLink()` after sending (see [Embedded Signing](#embedded-signing)). Optional `signingOrder` (given for every recipient of a document or for none) makes recipients sign one after another: each recipient is activated — and emailed their signing link — once everyone with a lower value has signed, and the `envelope.recipient.activated` webhook event fires at that moment. Optional `autoSign` applies the stored signature of the referenced recipient on their behalf when their turn to sign comes, with no signing session or email (see [Automatic Signing](#automatic-signing)). Optional `sendSignedCopy` controls whether the recipient is emailed the signed document when the document completes; it defaults to `true` for recipients who sign through the emailed signing link and `false` for embedded and automatic signing recipients.

```php
use PdfGate\Enum\EnvelopeStatus;

$envelope = $client->createEnvelope([
    'requesterName' => 'John Doe',
    'documents' => [
        [
            'sourceDocumentId' => '6642381c5c61',
            'name' => 'Employment Agreement',
            'recipients' => [
                [
                    'email' => 'anna@example.com',
                    'name' => 'Anna Smith',
                    'signingOrder' => 1,
                ],
                [
                    'email' => 'bob@example.com',
                    'name' => 'Bob Jones',
                    'signingOrder' => 2,
                ],
            ],
        ],
    ],
    'metadata' => ['customerId' => 'cus_123'],
]);

if ($envelope->getStatus() === EnvelopeStatus::CREATED) {
    echo $envelope->getId();
}
```

### Set the Email Subject and Message, and Add Viewers

The signature request email can carry your own subject and message. Set `requestSubject` and `requestNote` on the envelope for every recipient, or on a recipient for that recipient only. A value on a recipient overrides the envelope's value and the default subject or text. The reminder emails use the same subject with `Reminder:` in front, and the same message.

```php
$envelope = $client->createEnvelope([
    'requesterName' => 'John Doe',
    'requestSubject' => 'Please sign {{documentName}}',
    'requestNote' => "Hi {{recipientName}},\n{{requesterName}} asks you to sign before Friday.",
    'viewers' => [
        ['email' => 'legal@example.com', 'name' => 'Legal Team'],
    ],
    'documents' => [
        [
            'sourceDocumentId' => '6642381c5c61',
            'name' => 'Employment Agreement',
            'recipients' => [
                ['email' => 'anna@example.com', 'name' => 'Anna Smith'],
                [
                    'email' => 'mark@example.com',
                    'name' => 'Mark Jones',
                    'requestSubject' => 'Your countersignature is needed',
                    'requestNote' => 'Mark, please countersign after Anna.',
                ],
            ],
        ],
    ],
]);

foreach ($envelope->getViewers() as $viewer) {
    echo $viewer->getEmail();
}
```

- `requestSubject` is one line of up to 200 characters. `requestNote` is plain text of up to 2,000 characters and keeps its line breaks.
- The placeholders `{{documentName}}`, `{{recipientName}}` and `{{requesterName}}` are replaced with the real values when the email is sent. Any other placeholder is refused.
- `viewers` are up to 10 people who do not sign. Each viewer gets an email when a document of the envelope is completed, with a link to the signed documents and their audit logs. A viewer cannot be a recipient of the envelope, and viewers cannot be changed after the envelope is created. The link is returned by `getPreviewLink()` on each viewer once a document is completed.

### Send Envelope

```php
use PdfGate\Enum\EnvelopeStatus;

$sentEnvelope = $client->sendEnvelope('69c0fa44f83ca6a7015f1c8c');

if ($sentEnvelope->getStatus() === EnvelopeStatus::IN_PROGRESS) {
    echo 'Envelope emails have been sent.';
}
```

### Get Envelope

```php
use PdfGate\Enum\EnvelopeStatus;

$envelope = $client->getEnvelope('69c0fa44f83ca6a7015f1c8c');

if ($envelope->getStatus() === EnvelopeStatus::IN_PROGRESS) {
    echo 'Envelope is still awaiting signatures.';
}
```

### Void Envelope

Cancel an envelope in `created` or `in_progress` status. Recipients who have not signed are notified by email and their signing links stop working; documents already signed by all recipients are not affected. The optional reason is visible to recipients.

```php
use PdfGate\Enum\EnvelopeStatus;

$voided = $client->voidEnvelope('69c0fa44f83ca6a7015f1c8c', 'Contract terms changed');

if ($voided->getStatus() === EnvelopeStatus::VOIDED) {
    echo 'Envelope has been voided.';
}
```

### Delete Envelope

Permanently delete an envelope and the files it produced (signed documents and audit logs). Recipient data is anonymized and recipients lose access; source documents are not deleted. Only envelopes in `draft`, `completed`, `expired`, or `voided` status can be deleted — void an active envelope first.

```php
$client->deleteEnvelope('69c0fa44f83ca6a7015f1c8c');
```

### Embedded Signing

Embedded recipients sign inside your own application through an embed link and receive no emails from PDFGate. Create the envelope with an `embedded` recipient, send it, then create an embed link and render the returned URL in an iframe.

```php
$envelope = $client->createEnvelope([
    'requesterName' => 'John Doe',
    'documents' => [
        [
            'sourceDocumentId' => '6642381c5c61',
            'name' => 'Employment Agreement',
            'recipients' => [
                [
                    'email' => 'anna@example.com',
                    'name' => 'Anna Smith',
                    'embedded' => true,
                ],
            ],
        ],
    ],
]);

$client->sendEnvelope($envelope->getId());
```

The envelope must be in `in_progress` status and the link expires after 10 minutes, so create it when the signer is ready — one link per signing session.

```php
$embedLink = $client->createEmbedLink($envelope->getId(), [
    'documentId' => '6642381c5c61',
    'recipientId' => 'rcp_1a2b3c4d5e6f',
    'returnUrl' => 'https://example.com/signed',
]);

echo '<iframe src="' . htmlspecialchars($embedLink->getUrl()) . '"></iframe>';
```

When the session ends the iframe redirects to `returnUrl` with `event` (`signing_complete`, `voided`, `expired` or `not_found`), `envelopeId`, `documentId` and `recipientId` appended as query parameters; existing `returnUrl` query parameters are preserved.

### Change an Envelope Recipient

Replace a recipient who has not signed with another recipient, on an envelope in `created` or `in_progress` status. A recipient who has signed a document cannot be changed on that document. The new recipient is an existing recipient and must be different from the one being replaced, so create a new person with `createRecipient()` first. The new recipient keeps the role, fields and signing order of the previous one.

```php
$newRecipient = $client->createRecipient([
    'email' => 'maria@example.com',
    'name' => 'Maria Jones',
]);

$envelope = $client->changeEnvelopeRecipient('69c0fa44f83ca6a7015f1c8c', [
    'recipientId' => 'rcp_1a2b3c4d5e6f', // the recipient to replace
    'newRecipientId' => $newRecipient->getId(),
    'documentIds' => ['6642381c5c61'], // optional
]);

echo $envelope->getDocuments()[0]->getRecipients()[0]->getRecipientId();
```

Without `documentIds` the change applies to every document of the envelope that the recipient has not signed. The change applies to all of the documents or to none. An embedded recipient stays embedded, and embed links created before the change stop working, so always create a new link with `createEmbedLink()` and the `recipientId` of the new recipient. Each changed document triggers the `envelope.recipient.changed` webhook event (`WebhookEventType::ENVELOPE_RECIPIENT_CHANGED`) with `sourceDocumentId`, `newRecipientId` and `previousRecipientId`.

### Branding

A branding is a logo and an optional colour. An envelope with a branding shows them in its signing emails, on its signing page and in its audit log, in place of the PDFGate logo and colours.

```php
$branding = $client->createBranding([
    'name' => 'Acme Corp',
    'logo' => new \CURLFile('/path/to/logo.png', 'image/png', 'logo.png'),
    'primaryColor' => '#0055d4', // optional
    'isDefault' => true, // optional
    'metadata' => ['brand' => 'acme'], // optional
]);

$envelope = $client->createEnvelope([
    'requesterName' => 'John Doe',
    'brandingId' => $branding->getId(),
    'documents' => [
        [
            'sourceDocumentId' => '6642381c5c61',
            'name' => 'Employment Agreement',
            'recipients' => [
                ['email' => 'anna@example.com', 'name' => 'Anna Smith'],
            ],
        ],
    ],
]);

$brandings = $client->listBrandings(['name' => 'Acme Corp'])->getBrandings();
$fetched = $client->getBranding($branding->getId());

// Only the fields you pass change. Pass a new `logo` to replace the image.
$updated = $client->updateBranding($branding->getId(), [
    'name' => 'Acme',
    'primaryColor' => null, // removes the colour
]);

$client->deleteBranding($branding->getId());
```

- The logo must be a PNG or JPG file of 200 KB or less. Its width and its height can be up to 2000 pixels each.
- `primaryColor` is a hex value such as `#0055d4` and must be dark enough for white text.
- The default branding is used for every envelope that is created without a `brandingId`. Pass `'brandingId' => null` to create an envelope with no branding.
- A change to a branding applies to every envelope that uses it, including envelopes that were already sent. The address of a replaced logo keeps working. The ending of `logoUrl` follows the file type, so it changes when a PNG is replaced with a JPG. The new image can take up to 10 minutes to appear. When a branding is deleted, those envelopes show the PDFGate logo and colours again.

### Signing Templates

A signing template holds one or more documents with their fillable fields and roles, and is sent for signing more than once. You create the template once from stored documents and create an envelope from it for each set of recipients.

```php
$template = $client->createSigningTemplate([
    'name' => 'Employment contract',
    'documents' => [
        ['sourceDocumentId' => '6642381c5c61', 'name' => 'Contract'],
    ],
    'metadata' => ['department' => 'hr'], // optional
]);

// Each document lists its roles, and each role lists its fields.
$document = $template->getDocuments()[0];
foreach ($document->getRoles() as $role) {
    echo $role->getName();
}

$envelope = $client->createSigningTemplateEnvelope($template->getId(), [
    'requesterName' => 'John Doe',
    'documents' => [
        [
            'documentId' => $document->getDocumentId(),
            'recipients' => [
                ['role' => 'employee', 'email' => 'anna@example.com', 'name' => 'Anna Smith'],
                ['role' => 'manager', 'email' => 'john@example.com', 'name' => 'John Doe'],
            ],
        ],
    ],
]);
echo $envelope->getTemplate()->getVersion(); // 1

$client->sendEnvelope($envelope->getId());

$list = $client->listSigningTemplates(['limit' => 20]);
$signingTemplates = $list->getSigningTemplates();
$hasMore = $list->hasMore();
$fetched = $client->getSigningTemplate($template->getId());

// Only the fields you pass change. `documents` replaces every document of the template.
$updated = $client->updateSigningTemplate($template->getId(), [
    'name' => 'Employment contract 2026',
]);

$client->deleteSigningTemplate($template->getId());
```

- A source document must be a stored document with fillable fields. The template gets its own copy, so a later change or deletion of the source document does not change the template.
- The roles of a template document come from the `role` of its fields. A document whose fields have no role gets one role named `Recipient 1`.
- `createSigningTemplateEnvelope()` takes the payload of `createEnvelope()`, with each document named by the `documentId` it has in the template. The request must include every document of the template, each recipient needs a `role` of its document, and every role needs exactly one recipient.
- The envelope gets its own copy of every document and is created in the `created` status, so it is sent with `sendEnvelope()`. Its `getTemplate()` holds the ID of the template and the version it had when the envelope was created, and is `null` on an envelope that was not created from a signing template.
- The version goes up by one when an envelope is created after the documents, the roles or the fields of the template changed. `getVersion()` is `null` on a template until its first envelope.
- Signing templates built in the dashboard are returned by these methods too.

### Manage Recipients

Store recipients once and reference them from envelopes by `recipientId`. Emails are not unique — every `createRecipient()` call creates a new recipient — so list existing recipients first when reuse is intended.

```php
// Email is stored lowercased and cannot be changed later.
$recipient = $client->createRecipient([
    'email' => 'anna@example.com',
    'name' => 'Anna Smith',
    'metadata' => ['customerId' => 'cus_123'],
]);

// Case-insensitive lookup, newest first.
$recipients = $client->listRecipients(['email' => 'anna@example.com'])->getRecipients();

$fetched = $client->getRecipient($recipient->getId());

// Updates do not affect existing envelopes; they keep the recipient
// name they were created with.
$updated = $client->updateRecipient($recipient->getId(), [
    'name' => 'Anna Jones',
]);

// Removes the recipient's personal data from the directory; envelopes
// already sent are not affected. A recipient with an active stored
// signature or a pending enrolment cannot be deleted until the signature
// is removed (see Automatic Signing).
$client->deleteRecipient($recipient->getId());
```

### Automatic Signing

A recipient can store a reusable signature once, and later envelopes apply it on their behalf with no signing session. Request the enrolment, and PDFGate emails the recipient a link where they verify their email with a one-time code, accept the authorization text and type, draw or upload their signature. The link is valid for 7 days; calling `requestRecipientSignature()` again replaces a pending request.

```php
use PdfGate\Enum\StoredSignatureStatus;

$pending = $client->requestRecipientSignature($recipient->getId());
echo $pending->getSignature()->getStatus(); // "pending"

// Once the recipient completes the enrolment (webhook event
// `recipient.signature.enrolled`), the signature is active.
$enrolled = $client->getRecipient($recipient->getId());
$signature = $enrolled->getSignature();
if ($signature !== null && $signature->getStatus() === StoredSignatureStatus::ACTIVE) {
    echo $signature->getImage(); // PNG data URL
}

// Sign automatically: the recipient is signed at send, or when their turn
// in the signing order comes. No signing email is sent.
$envelope = $client->createEnvelope([
    'requesterName' => 'HR',
    'documents' => [
        [
            'sourceDocumentId' => '6642381c5c61',
            'name' => 'Employment Agreement',
            'recipients' => [
                [
                    'email' => 'anna@example.com',
                    'name' => 'Anna Smith',
                    'role' => 'employee',
                    'signingOrder' => 1,
                ],
                [
                    'recipientId' => $recipient->getId(),
                    'role' => 'ceo',
                    'signingOrder' => 2,
                    'autoSign' => true,
                ],
            ],
        ],
    ],
]);

// Remove the stored signature or cancel a pending enrolment.
$client->removeRecipientSignature($recipient->getId());
```

`autoSign` requires `recipientId` pointing to a recipient with an active stored signature and cannot be combined with `embedded`. Every required field of the recipient must already have a value before the document is sent, except signature and auto-filled date fields. If the stored signature is removed before the turn comes, a signing link is emailed instead. The audit log records every automatic signature with the enrolment details.

The `RecipientStoredSignature` object returned by `getSignature()` carries `getStatus()` (`pending`, `active` or `revoked`, see `StoredSignatureStatus`), `getRequestedAt()`, `getAdoptionMethod()` (see `SignatureAdoptionMethod`), `getEnrolledAt()`, `getRevokedAt()`, `getLastUsedAt()` and `getUseCount()`. `getImage()` is set by `getRecipient()` only while the signature is active. Removing an active signature fires the `recipient.signature.revoked` webhook event, and envelopes already waiting on it fall back to a signing link emailed to the recipient.

### Download File

```php
$stream = $client->getFile($documentId);
$output = fopen('output.pdf', 'wb');
stream_copy_to_stream($stream, $output);
fclose($output);
fclose($stream);
```

### Add Form Fields

```php
use PdfGate\Enum\DocumentFieldType;

$doc = $client->addFormFields([
    'documentId' => $documentId,
    // Customize placeholder fields detected in the PDF, keyed by field name.
    'fieldOverrides' => [
        'signature' => ['role' => 'signer', 'optional' => false],
    ],
    // Or place fields at explicit positions on a given page.
    'fields' => [
        [
            'name' => 'signed_on',
            'type' => DocumentFieldType::DATE,
            'page' => 1,
            'x' => 100,
            'y' => 650,
            'width' => 160,
            'height' => 24,
        ],
    ],
]);
```

### Flatten Specific Fields

```php
$flattened = $client->flattenPdf([
    'documentId' => $documentId,
    // Omit fieldNames to flatten the whole document.
    'fieldNames' => ['signature', 'date'],
]);
```

### Delete a Document

```php
$client->deleteDocument($documentId);
```

### Manage Webhooks

```php
use PdfGate\Enum\WebhookEventType;

// The returned secret is shown only once — store it to verify payloads.
$webhook = $client->createWebhook([
    'url' => 'https://example.com/pdfgate-callback',
    'eventTypes' => [
        WebhookEventType::ENVELOPE_COMPLETED,
        WebhookEventType::ENVELOPE_SENT,
    ],
    'description' => 'Production signing events',
]);

$fetched = $client->getWebhook($webhook->getId());

// List the webhooks that receive an event.
$webhooks = $client->listWebhooks([
    'eventType' => [WebhookEventType::ENVELOPE_COMPLETED],
])->getWebhooks();

$client->deleteWebhook($webhook->getId());
```

### Lists

Six methods list the records of your account: `listDocuments()`, `listEnvelopes()`, `listRecipients()`, `listSigningTemplates()`, `listBrandings()` and `listWebhooks()`. They all work the same way.

- Each method takes one optional array of parameters and works with no arguments.
- Records come newest first, one page at a time.
- `limit` is the number of records on a page, from 1 to 100, 10 by default.
- The response has a getter for its records and `hasMore()`. When `hasMore()` is `true`, send the ID of the last record as `startingAfter` to get the next page.
- Every filter is an exact match, and a record must match all the filters you send.
- A filter that takes several values is an array, and a record with any of the values matches.
- A date is a `DateTimeInterface` or an ISO 8601 string. A `DateTimeInterface` is sent in UTC and a string is sent as given. `...After` includes the moment and `...Before` leaves it out.
- `metadata` matches top-level keys of the metadata, up to 10 keys. Each value is a string, a number or a boolean.

```php
use PdfGate\Enum\EnvelopeStatus;

// The newest 10 documents.
$list = $client->listDocuments();
$documents = $list->getDocuments();
$hasMore = $list->hasMore();

// Every envelope of one customer that is still open, page by page.
$query = [
    'status' => [EnvelopeStatus::CREATED, EnvelopeStatus::IN_PROGRESS],
    'metadata' => ['customerId' => 'cus_123'],
    'limit' => 100,
];
do {
    $page = $client->listEnvelopes($query);
    foreach ($page->getEnvelopes() as $envelope) {
        echo $envelope->getId() . ' ' . $envelope->getStatus() . PHP_EOL;
        // The ID of the last envelope of the page starts the next page.
        $query['startingAfter'] = $envelope->getId();
    }
} while ($page->hasMore());

// Documents generated in December 2026.
$december = $client->listDocuments([
    'type' => ['from_html'],
    'createdAfter' => '2026-12-01',
    'createdBefore' => new \DateTimeImmutable('2027-01-01T00:00:00Z'),
]);
```

| Method | Records | Filters besides `limit`, `startingAfter`, `createdAfter` and `createdBefore` |
| --- | --- | --- |
| `listDocuments()` | `getDocuments()` | `type`, `status`, `derivedFrom`, `envelopeId`, `metadata`, `expiresAfter`, `expiresBefore` |
| `listEnvelopes()` | `getEnvelopes()` | `status`, `source`, `recipientEmail`, `recipientId`, `templateId`, `brandingId`, `documentId`, `metadata`, `completedAfter`, `completedBefore`, `expiresAfter`, `expiresBefore` |
| `listRecipients()` | `getRecipients()` | `email`, `name`, `signatureStatus`, `envelopeId`, `metadata`, `lastUsedAfter`, `lastUsedBefore` |
| `listSigningTemplates()` | `getSigningTemplates()` | `name`, `documentId`, `role`, `metadata` |
| `listBrandings()` | `getBrandings()` | `name`, `isDefault`, `metadata` |
| `listWebhooks()` | `getWebhooks()` | `status`, `eventType`, `url` |

A listed document has no file URL, so `getFileUrl()` returns `null`. Call `getDocument()` for a link to its file. A listed envelope has the fields of each recipient with their name and type only. Call `getEnvelope()` for their values. Draft envelopes are listed only when `status` asks for them. A recipient of a draft envelope can have no email yet, and `getEmail()` then returns `null`.

For complete operation examples (`flattenPdf`, `addFormFields`, `compressPdf`, `protectPdf`, `watermarkPdf`, `extractPdfFormData`, `listDocuments`, `getDocument`, `deleteDocument`, `createEnvelope`, `sendEnvelope`, `listEnvelopes`, `getEnvelope`, `createEmbedLink`, `changeEnvelopeRecipient`, `createBranding`, `listBrandings`, `getBranding`, `updateBranding`, `deleteBranding`, `createSigningTemplate`, `listSigningTemplates`, `getSigningTemplate`, `updateSigningTemplate`, `deleteSigningTemplate`, `createSigningTemplateEnvelope`, `createRecipient`, `listRecipients`, `getRecipient`, `updateRecipient`, `deleteRecipient`, `requestRecipientSignature`, `removeRecipientSignature`, `createWebhook`, `listWebhooks`, `getWebhook`, `deleteWebhook`), see [API](docs/guides/api.md).

To download generated files, enable **Save files for one month** in PDFGate Dashboard settings.

## Error Handling

Non-2xx responses throw `PdfGate\Exception\ApiException` with:

- `getStatusCode()`
- `getResponseBody()` (truncated)

Transport and parsing failures throw `PdfGate\Exception\TransportException` and preserve original causes.
Webhook verification failures throw `PdfGate\Exception\SignatureVerificationException`.

See [Error handling guide](docs/guides/error-handling.md) for patterns and retry guidance.

## Webhook Verification

Use [WebhookSignatureVerifier](src/Webhook/WebhookSignatureVerifier.php) to verify the `x-pdfgate-signature` header against the raw request body and your webhook secret.

```php
use PdfGate\Exception\SignatureVerificationException;
use PdfGate\Webhook\WebhookSignatureVerifier;

$secret = 'whsecret_...';
$signatureHeader = $_SERVER['HTTP_X_PDFGATE_SIGNATURE'] ?? null;
$rawBody = file_get_contents('php://input');

try {
    WebhookSignatureVerifier::verify($secret, $signatureHeader, $rawBody === false ? '' : $rawBody);
    http_response_code(200);
} catch (SignatureVerificationException $e) {
    error_log($e->getMessage());
    http_response_code(400);
}
```

## Development

This section is the source of truth for setup and test commands.

### Local setup

```bash
composer install
```

### Run tests

Unit tests:

```bash
composer run test:unit
```

Acceptance tests (real API calls):

```bash
PDFGATE_API_KEY=your_key composer run test:acceptance
```

### Static analysis

```bash
composer run stan
```

### Build documentation

Generate API docs (requires phpDocumentor in PATH, or `PHPDOC_BIN`):

```bash
composer run docs:api
```

Render the curated guides into the published site layout:

```bash
composer run docs:site
```

Validate markdown links:

```bash
composer run docs:check-links
```

Run both:

```bash
composer run docs:build
```

The combined docs site is generated into `build/docs/site`, with curated guides at the site root and API reference under `build/docs/site/api`. GitHub Pages publishes that combined artifact.

### Generate the changelog manually

If you want to update `CHANGELOG.md` before or after making a release, run the generator
manually. It reads commit subjects since the previous semver tag and updates `CHANGELOG.md`
for the release version you provide.

Generate changelog content for a release version:

```bash
RELEASE_VERSION=1.2.3 php scripts/prepare-release.php
```

Preview the update without writing `CHANGELOG.md`:

```bash
DRY_RUN=1 RELEASE_VERSION=1.2.3 php scripts/prepare-release.php
```

If there are no updates since the previous release, the script generates a fallback `Changed` note instead of failing.
