# Usage Guide

## Generate PDF

```php
$client->generatePdf([
    'html' => '<h1>Hello</h1>',
    'pageSizeType' => 'a4',
    'printBackground' => true,
    'metadata' => ['source' => 'sdk'],
]);
```

## Upload File

If both `file` and `url` are passed, `uploadFile()` prioritizes `file` and sends multipart form data.

```php
$client->uploadFile([
    'file' => new \CURLFile('/absolute/path/source.pdf', 'application/pdf', 'source.pdf'),
    'preSignedUrlExpiresIn' => 1200,
]);
```

```php
$client->uploadFile([
    'url' => 'https://example.com/source.pdf',
    'preSignedUrlExpiresIn' => 1200,
]);
```

## Create Envelope

`createEnvelope()` sends JSON with nested envelope documents and recipients. Optional fields like `metadata` and recipient `role` are omitted automatically when set to `null`. Each recipient is given either as `email` and `name` or as the `recipientId` of a stored recipient (see [Create Recipient](#create-recipient)). Recipients marked `embedded` receive no email and get their signing links via `createEmbedLink()` after sending. Optional `signingOrder` (given for every recipient of a document or for none) makes recipients sign one after another: each recipient is activated — and emailed their signing link — once everyone with a lower value has signed, and the `envelope.recipient.activated` webhook event fires at that moment. Optional `autoSign` applies the stored signature of the referenced recipient on their behalf when their turn to sign comes, with no signing session or email; it requires `recipientId` pointing to a recipient with an active stored signature (see [Request Recipient Signature](#request-recipient-signature)) and cannot be combined with `embedded`. Optional `sendSignedCopy` controls whether the recipient is emailed the signed document when the document completes; it defaults to `true` for recipients who sign through the emailed signing link and `false` for embedded and automatic signing recipients.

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
```

## Set the Email Subject and Message, and Add Viewers

`createEnvelope()` takes `requestSubject` and `requestNote` for the signature request email, and `viewers`. Set `requestSubject` and `requestNote` on the envelope for every recipient, or on a recipient for that recipient only. A value on a recipient overrides the envelope's value and the default subject or text. The reminder emails use the same subject with `Reminder:` in front, and the same message.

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

## Send Envelope

`sendEnvelope()` emails each recipient a secure signing link. Links stay valid until the envelope expires (30 days after creation by default, configurable with `expiresInDays` or the account's signing settings) and recipients must complete OTP verification before entering the signing flow. Embedded recipients receive no email; create their signing links with `createEmbedLink()` after sending.

```php
$sentEnvelope = $client->sendEnvelope('69c0fa44f83ca6a7015f1c8c');
```

## List Envelopes

`listEnvelopes()` returns the envelopes of the account, newest first, one page at a time. It works with no arguments. See [Lists](#lists) for the paging, the dates and the `metadata` filter that every list shares.

```php
use PdfGate\Enum\EnvelopeSource;
use PdfGate\Enum\EnvelopeStatus;

$list = $client->listEnvelopes([
    'status' => [EnvelopeStatus::CREATED, EnvelopeStatus::IN_PROGRESS],
    'source' => EnvelopeSource::API,
    'metadata' => ['customerId' => 'cus_123'],
]);

foreach ($list->getEnvelopes() as $envelope) {
    echo $envelope->getId();
}
```

- `status` takes one or more `EnvelopeStatus` values. Draft envelopes are returned only when `status` asks for them. A recipient of a draft envelope can have no email yet, and `getEmail()` then returns `null`.
- `source` is `EnvelopeSource::API` or `EnvelopeSource::DASHBOARD`.
- `recipientEmail`, `recipientId`, `templateId`, `brandingId` and `documentId` return the envelopes that have that recipient, signing template, branding or document.
- `completedAfter`, `completedBefore`, `expiresAfter` and `expiresBefore` are dates.
- The fields of a recipient carry their name and type only. Use `getEnvelope()` to read their values.

## Get Envelope

`getEnvelope()` retrieves the current envelope state so you can inspect overall status, document progress, and recipient status details.

```php
$envelope = $client->getEnvelope('69c0fa44f83ca6a7015f1c8c');
```

## Void Envelope

`voidEnvelope()` cancels an envelope in `created` or `in_progress` status. Recipients who have not signed are notified by email and their signing links stop working; documents already signed by all recipients are not affected. The optional reason is visible to recipients.

```php
$voided = $client->voidEnvelope('69c0fa44f83ca6a7015f1c8c', 'Contract terms changed');
```

## Delete Envelope

`deleteEnvelope()` permanently deletes an envelope and the files it produced (signed documents and audit logs). Recipient data is anonymized and recipients lose access; source documents are not deleted. Only envelopes in `draft`, `completed`, `expired`, or `voided` status can be deleted — void an active envelope first.

```php
$client->deleteEnvelope('69c0fa44f83ca6a7015f1c8c');
```

## Create Embed Link

`createEmbedLink()` creates a short-lived signing link for an embedded recipient; render the returned URL in an iframe inside your application. The envelope must be in `in_progress` status and the link expires after 10 minutes, so create it when the signer is ready (one link per signing session). When the session ends the iframe redirects to `returnUrl` with `event` (`signing_complete`, `voided`, `expired` or `not_found`), `envelopeId`, `documentId` and `recipientId` appended as query parameters; existing `returnUrl` query parameters are preserved.

```php
$embedLink = $client->createEmbedLink('69c0fa44f83ca6a7015f1c8c', [
    'documentId' => '6642381c5c61',
    'recipientId' => 'rcp_1a2b3c4d5e6f',
    'returnUrl' => 'https://example.com/signed',
]);

echo $embedLink->getUrl();
```

## Change an Envelope Recipient

`changeEnvelopeRecipient()` replaces a recipient who has not signed with another recipient, on an envelope in `created` or `in_progress` status. A recipient who has signed a document cannot be changed on that document. The new recipient is an existing recipient and must be different from the one being replaced, so create a new person with `createRecipient()` first. The new recipient keeps the role, fields and signing order of the previous one.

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

## Create Branding

`createBranding()` creates a branding. A branding is a logo and an optional colour. An envelope with a branding shows them in its signing emails, on its signing page and in its audit log, in place of the PDFGate logo and colours. The request is sent as `multipart/form-data` with the logo as a `CURLFile`.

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
```

- The logo must be a PNG or JPG file of 200 KB or less. Its width and its height can be up to 2000 pixels each.
- `primaryColor` is a hex value such as `#0055d4` and must be dark enough for white text.
- The default branding is used for every envelope that is created without a `brandingId`. Pass `'brandingId' => null` to create an envelope with no branding.

## List Brandings

`listBrandings()` returns the brandings of the account, newest first, one page at a time. It works with no arguments. See [Lists](#lists) for the paging, the dates and the `metadata` filter that every list shares.

```php
$list = $client->listBrandings(['name' => 'Acme Corp']);

foreach ($list->getBrandings() as $branding) {
    echo $branding->getName();
}
```

- `name` returns the brandings with that name.
- `isDefault` returns the default branding when `true` and the other brandings when `false`.

## Get Branding

`getBranding()` retrieves a branding by ID.

```php
$branding = $client->getBranding('6a1b2c3d4e5f6a7b8c9d0e1f');
```

## Update Branding

`updateBranding()` changes only the fields you pass. Pass a new `logo` to replace the image. A `primaryColor` of `null` removes the colour, and a given `metadata` replaces the stored metadata as a whole. A change applies to every envelope that uses the branding, including envelopes that were already sent. The address of a replaced logo keeps working. The ending of `logoUrl` follows the file type, so it changes when a PNG is replaced with a JPG. The new image can take up to 10 minutes to appear.

```php
$updated = $client->updateBranding('6a1b2c3d4e5f6a7b8c9d0e1f', [
    'name' => 'Acme',
    'primaryColor' => null, // removes the colour
]);
```

## Delete Branding

`deleteBranding()` deletes a branding. Envelopes that used it show the PDFGate logo and colours again.

```php
$client->deleteBranding('6a1b2c3d4e5f6a7b8c9d0e1f');
```

## Create Signing Template

`createSigningTemplate()` creates a signing template from stored documents with fillable fields. A signing template holds one or more documents with their fields and roles, and is sent for signing more than once. The template gets its own copy of each source document, so a later change or deletion of a source document does not change the template.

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

    foreach ($role->getFields() as $field) {
        echo $field->getName() . ' ' . $field->getType();
    }
}
```

- A source document must be a stored document with fillable fields.
- The roles of a template document come from the `role` of its fields. A document whose fields have no role gets one role named `Recipient 1`.
- `getVersion()` is `null` on a template until its first envelope.

## List Signing Templates

`listSigningTemplates()` returns the signing templates of the account, newest first, one page at a time. It works with no arguments. Signing templates built in the dashboard are returned too. See [Lists](#lists) for the paging, the dates and the `metadata` filter that every list shares.

```php
$list = $client->listSigningTemplates(['role' => 'employee', 'limit' => 20]);

foreach ($list->getSigningTemplates() as $template) {
    echo $template->getName();
}

echo $list->hasMore() ? 'more pages' : 'last page';
```

- `name` returns the signing templates with that name.
- `documentId` returns the signing template that has a document with that `documentId`.
- `role` returns the signing templates that have a role with that name.

## Get Signing Template

`getSigningTemplate()` retrieves a signing template by ID, with its documents, the roles of each document and the fields of each role.

```php
$template = $client->getSigningTemplate('6b34e0c305be1e3d59c8f352');
```

## Update Signing Template

`updateSigningTemplate()` changes only the fields you pass, and at least one of `name`, `metadata` and `documents` is needed. A given `metadata` replaces the stored metadata as a whole. `documents` replaces every document of the template with new copies, and each new document gets a new `documentId`. Envelopes created before the update keep their own documents and their template version.

```php
$updated = $client->updateSigningTemplate('6b34e0c305be1e3d59c8f352', [
    'name' => 'Employment contract 2026',
]);
```

## Delete Signing Template

`deleteSigningTemplate()` deletes a signing template and the files of its documents. Envelopes created from the template are not affected. Each one has its own copy of the documents and keeps the ID and the version of the template.

```php
$client->deleteSigningTemplate('6b34e0c305be1e3d59c8f352');
```

## Create Envelope from a Signing Template

`createSigningTemplateEnvelope()` creates an envelope from a signing template. It takes the payload of `createEnvelope()`, with each document named by the `documentId` it has in the template. The document `name` is optional and defaults to the name the document has in the template.

```php
$template = $client->getSigningTemplate('6b34e0c305be1e3d59c8f352');

$envelope = $client->createSigningTemplateEnvelope($template->getId(), [
    'requesterName' => 'John Doe',
    'documents' => [
        [
            'documentId' => $template->getDocuments()[0]->getDocumentId(),
            'recipients' => [
                ['role' => 'employee', 'email' => 'anna@example.com', 'name' => 'Anna Smith'],
                ['role' => 'manager', 'email' => 'john@example.com', 'name' => 'John Doe'],
            ],
        ],
    ],
]);

echo $envelope->getTemplate()->getId();
echo $envelope->getTemplate()->getVersion(); // 1

$client->sendEnvelope($envelope->getId());
```

- The request must include every document of the template, each recipient needs a `role` of its document, and every role needs exactly one recipient.
- The envelope gets its own copy of every document and is created in the `created` status, so it is sent with `sendEnvelope()`.
- `getTemplate()` holds the ID of the template and the version it had when the envelope was created. It is `null` on an envelope that was not created from a signing template.
- The version goes up by one when an envelope is created after the documents, the roles or the fields of the template changed.

## Create Recipient

`createRecipient()` stores a recipient so envelopes can reference them by `recipientId`. The email is stored lowercased and cannot be changed later. Emails are not unique; every call creates a new recipient, so list existing recipients first when reuse is intended.

```php
$recipient = $client->createRecipient([
    'email' => 'anna@example.com',
    'name' => 'Anna Smith',
    'metadata' => ['customerId' => 'cus_123'],
]);
```

## List Recipients

`listRecipients()` returns the recipients stored in the account, newest first, one page at a time. It works with no arguments. See [Lists](#lists) for the paging, the dates and the `metadata` filter that every list shares.

```php
$list = $client->listRecipients(['email' => 'anna@example.com']);

foreach ($list->getRecipients() as $recipient) {
    echo $recipient->getId();
}
```

- `email` matches in any letter case. The same email may map to several recipients.
- `name` returns the recipients with that name.
- `signatureStatus` takes one or more `StoredSignatureStatus` values.
- `envelopeId` returns the recipients of that envelope.
- `lastUsedAfter` and `lastUsedBefore` are dates.
- The image of a stored signature is not returned. Use `getRecipient()` to read it.

## Get Recipient

`getRecipient()` retrieves a stored recipient by ID.

```php
$recipient = $client->getRecipient('rcp_1a2b3c4d5e6f');
```

## Update Recipient

`updateRecipient()` updates a stored recipient's name or metadata. The email cannot be changed. Existing envelopes are not affected; they keep the recipient name they were created with.

```php
$updated = $client->updateRecipient('rcp_1a2b3c4d5e6f', [
    'name' => 'Anna Jones',
]);
```

## Delete Recipient

`deleteRecipient()` deletes a stored recipient. The record is kept with its personal data removed, so later reads return 404 and a new envelope to the same address creates a fresh recipient. Envelopes already sent are not affected. A recipient with an active stored signature or a pending enrolment cannot be deleted: call `removeRecipientSignature()` first.

```php
$client->deleteRecipient('rcp_1a2b3c4d5e6f');
```

## Request Recipient Signature

`requestRecipientSignature()` starts automatic signing for a recipient: PDFGate emails them a link to store a reusable signature. The recipient verifies their email with a one-time code, accepts the authorization text and types, draws or uploads their signature. The link is valid for 7 days; calling this again replaces a pending request. Once the enrolment is complete the `recipient.signature.enrolled` webhook event fires and envelopes can set `autoSign` on this recipient. Rejected when the recipient has no email or already has an active stored signature.

```php
$pending = $client->requestRecipientSignature('rcp_1a2b3c4d5e6f');

echo $pending->getSignature()->getStatus(); // "pending"
```

The `RecipientStoredSignature` object returned by `getSignature()` carries `getStatus()` (`pending`, `active` or `revoked`, see `StoredSignatureStatus`), `getRequestedAt()`, `getAdoptionMethod()` (see `SignatureAdoptionMethod`), `getEnrolledAt()`, `getRevokedAt()`, `getLastUsedAt()` and `getUseCount()`. `getImage()` (a PNG data URL) is set by `getRecipient()` only while the signature is active. `getSignature()` is `null` until an enrolment was requested.

## Remove Recipient Signature

`removeRecipientSignature()` removes the stored signature of a recipient, or cancels a pending enrolment so its link stops working. Envelopes already waiting on an automatic signature fall back to a signing link emailed to the recipient. Removing an active signature fires the `recipient.signature.revoked` webhook event. Idempotent: a recipient without a stored signature is returned unchanged.

```php
$recipient = $client->removeRecipientSignature('rcp_1a2b3c4d5e6f');
```

## Flatten PDF

```php
$client->flattenPdf([
    'documentId' => $id,
    'preSignedUrlExpiresIn' => 1200,
]);
```

## Compress PDF

```php
$client->compressPdf([
    'documentId' => $id,
    'linearize' => true,
]);
```

## Protect PDF

```php
$client->protectPdf([
    'documentId' => $id,
    'algorithm' => 'AES256',
    'ownerPassword' => 'ownerPassword',
    'userPassword' => 'userPassword',
    'disablePrint' => true,
    'disableCopy' => true,
]);
```

## Watermark PDF

`watermarkPdf()` always sends multipart form data and forces `jsonResponse=true`.

```php
$client->watermarkPdf([
    'documentId' => $id,
    'type' => 'text',
    'text' => 'Confidential',
    'fontColor' => 'rgb(156, 50, 168)',
    'rotate' => 30,
    'opacity' => 0.2,
]);
```

```php
$client->watermarkPdf([
    'documentId' => $id,
    'type' => 'image',
    'watermark' => new \CURLFile('/absolute/path/watermark.png'),
    'imageWidth' => 120,
    'imageHeight' => 120,
]);
```

## Extract PDF Form Data

```php
$formData = $client->extractPdfFormData([
    'documentId' => $id,
]);
```

## List Documents

`listDocuments()` returns the documents of the account, newest first, one page at a time. It works with no arguments. See [Lists](#lists) for the paging, the dates and the `metadata` filter that every list shares.

```php
$list = $client->listDocuments([
    'type' => ['from_html', 'uploaded'],
    'status' => ['completed'],
    'createdAfter' => '2026-12-01',
]);

foreach ($list->getDocuments() as $document) {
    echo $document->getId();
}
```

- `type` takes one or more of `from_html`, `uploaded`, `flattened`, `watermarked`, `encrypted`, `compressed`, `signed`, `signature_audit_log`, `document_fields_added` and `signing_template`.
- `status` takes one or more of `completed`, `processing`, `expired` and `failed`.
- `derivedFrom` returns the documents that were created from that document.
- `envelopeId` returns the source documents, the signed documents and the audit logs of that envelope.
- `expiresAfter` and `expiresBefore` are dates and compare the time the file of a document expires.
- The documents are returned without a file URL. Use `getDocument()` to get a link to the file of a document.

## Get Document Metadata

```php
$document = $client->getDocument($id, [
    'preSignedUrlExpiresIn' => 1200,
]);
```

## Get File Stream

```php
$stream = $client->getFile($id);
$output = fopen('output.pdf', 'wb');
stream_copy_to_stream($stream, $output);
fclose($output);
fclose($stream);
```

To download generated files, enable **Save files for one month** in PDFGate Dashboard settings.

## List Webhooks

`listWebhooks()` returns the webhooks of the account, newest first, one page at a time. It works with no arguments. See [Lists](#lists) for the paging and the dates that every list shares.

```php
use PdfGate\Enum\WebhookEventType;
use PdfGate\Enum\WebhookStatus;

$list = $client->listWebhooks([
    'status' => [WebhookStatus::ACTIVE],
    'eventType' => [WebhookEventType::ENVELOPE_COMPLETED],
]);

foreach ($list->getWebhooks() as $webhook) {
    echo $webhook->getUrl();
}
```

- `status` takes one or more `WebhookStatus` values.
- `eventType` takes one or more `WebhookEventType` values and returns the webhooks subscribed to any of them.
- `url` returns the webhook with that URL.
- The secret of a webhook is not returned.

## Lists

`listDocuments()`, `listEnvelopes()`, `listRecipients()`, `listSigningTemplates()`, `listBrandings()` and `listWebhooks()` all work the same way.

- Each method takes one optional array of parameters. Records come newest first, one page at a time.
- `limit` is the number of records on a page, from 1 to 100, 10 by default.
- The response has a getter for its records and `hasMore()`. When `hasMore()` is `true`, send the ID of the last record as `startingAfter` to get the next page.
- `createdAfter` and `createdBefore` are taken by every list.
- Every filter is an exact match, and a record must match all the filters you send.
- A filter that takes several values is an array, and a record with any of the values matches.
- A date is a `DateTimeInterface` or an ISO 8601 string such as `2026-12-01` or `2026-12-01T10:00:00Z`. A `DateTimeInterface` is sent in UTC and a string is sent as given. `...After` includes the moment and `...Before` leaves it out.
- `metadata` matches top-level keys of the metadata, up to 10 keys. Each value is a string, a number or a boolean. Webhooks have no `metadata` filter.

```php
$query = ['metadata' => ['customerId' => 'cus_123'], 'limit' => 100];

do {
    $page = $client->listDocuments($query);
    foreach ($page->getDocuments() as $document) {
        echo $document->getId();
        // The ID of the last document of the page starts the next page.
        $query['startingAfter'] = $document->getId();
    }
} while ($page->hasMore());
```

A refusal of the API, such as a `limit` above 100, is thrown as an `ApiException` with status 400.
