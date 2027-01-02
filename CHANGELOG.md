# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `voidEnvelope()` to cancel an envelope in `created` or `in_progress` status, with an optional recipient-visible reason.
- `deleteEnvelope()` to permanently delete an envelope and the files it produced.
- `expiresInDays` on the create envelope payload to control envelope and signing link expiration (min 1, max 90 days).
- `getExpiresAt()`, `getVoidedAt()` and `getVoidReason()` on `PdfGateEnvelope`.
- `VOIDED` constants on `EnvelopeStatus`, `EnvelopeDocumentStatus` and `DocumentRecipientStatus`.
- `ENVELOPE_VOIDED`, `ENVELOPE_DELETED` and `ENVELOPE_RECIPIENT_SIGNED` webhook event types.
- `createEmbedLink()` to create a short-lived signing link for an embedded recipient, plus the `EmbedLinkResponse` DTO.
- Recipient directory: `createRecipient()`, `listRecipients()`, `getRecipient()`, `updateRecipient()`, plus the `PdfGateRecipient` DTO.
- `recipientId` and `embedded` on envelope creation recipients; recipient `email`/`name` are now optional when `recipientId` is provided.
- `getRecipientId()` on `EnvelopeRecipientResponse`.
- `signingOrder` on envelope creation recipients to make recipients sign one after another.
- `getSigningOrder()` and `getActivatedAt()` on `EnvelopeRecipientResponse`.
- `ENVELOPE_RECIPIENT_ACTIVATED` webhook event type, fired when it becomes a recipient's turn to sign on a document with a signing order.
- `deleteRecipient()` to remove a stored recipient's personal data from the directory.
- Automatic signing: `requestRecipientSignature()` and `removeRecipientSignature()`, plus the `RecipientStoredSignature` DTO (`getSignature()` on `PdfGateRecipient`) and the `StoredSignatureStatus` / `SignatureAdoptionMethod` enums.
- `autoSign` and `sendSignedCopy` on envelope creation recipients; `isAutoSign()` and `isSendSignedCopy()` on `EnvelopeRecipientResponse`.
- `RECIPIENT_SIGNATURE_ENROLLED` and `RECIPIENT_SIGNATURE_REVOKED` webhook event types.
- `getAuditLogDocumentId()` on `EnvelopeDocumentResponse`, the audit log document created when a document completes.
- `changeEnvelopeRecipient()` to replace an envelope recipient who has not signed with another recipient, on all documents or on the documents given in `documentIds`.
- `ENVELOPE_RECIPIENT_CHANGED` webhook event type, fired for each document a recipient is changed on.
- Branding: `createBranding()`, `listBrandings()`, `getBranding()`, `updateBranding()` and `deleteBranding()`, plus the `PdfGateBranding` DTO. A branding is a logo and an optional colour shown in the signing emails, on the signing page and in the audit log.
- `brandingId` on the create envelope payload and `getBrandingId()` on `PdfGateEnvelope`. A `brandingId` of `null` creates an envelope with no branding.
- `requestSubject` and `requestNote` on the create envelope payload and on envelope creation recipients, to set the subject and the message of the signature request email; `getRequestSubject()` and `getRequestNote()` on `PdfGateEnvelope` and `EnvelopeRecipientResponse`.
- `viewers` on the create envelope payload, plus `getViewers()` on `PdfGateEnvelope` and the `EnvelopeViewerResponse` DTO. Viewers do not sign and get a link to the signed documents and their audit logs.
- Signing templates: `createSigningTemplate()`, `listSigningTemplates()`, `getSigningTemplate()`, `updateSigningTemplate()`, `deleteSigningTemplate()` and `createSigningTemplateEnvelope()`, plus the `PdfGateSigningTemplate`, `SigningTemplateDocumentResponse`, `SigningTemplateRoleResponse`, `SigningTemplateFieldResponse`, `SigningTemplateFieldOptionResponse`, `ListSigningTemplatesResponse` and `SigningTemplatePagination` DTOs. A signing template holds one or more documents with their fillable fields and roles, and is sent for signing more than once.
- `getTemplate()` on `PdfGateEnvelope` and the `EnvelopeTemplateResponse` DTO, with the ID and the version of the signing template an envelope was created from. It is `null` on an envelope that was not created from a signing template.
- Lists: `listDocuments()`, `listEnvelopes()` and `listWebhooks()`, plus the `ListDocumentsResponse`, `ListEnvelopesResponse` and `ListWebhooksResponse` DTOs and the `EnvelopeSource` enum. Every list returns one page of records, newest first, with `hasMore()`, and takes `limit`, `startingAfter`, `createdAfter`, `createdBefore` and its own filters in one optional array.
- `getMetadata()` and `getExpiresAt()` on `PdfGateDocumentMetadata`.

### Changed

- `getEmail()` on `EnvelopeRecipientResponse` returns `?string`. It is `null` for a recipient of a draft envelope that has no email yet, which used to throw.
- `getSize()` on `PdfGateDocumentMetadata` returns `?int`. It is `null` for a document that has no file yet, which used to throw.
- `listRecipients()` takes one optional array of paging and filters in place of an email, and returns a `ListRecipientsResponse` with `getRecipients()` and `hasMore()`. Use `listRecipients(['email' => $email])->getRecipients()` for the earlier lookup. It returns 10 recipients when no `limit` is sent. Recipients come newest first.
- `listBrandings()` takes one optional array of paging and filters and returns a `ListBrandingsResponse` with `getBrandings()` and `hasMore()`. It returns 10 brandings when no `limit` is sent.
- `listSigningTemplates()` takes `startingAfter` in place of `page`, plus the `name`, `documentId`, `role`, `metadata`, `createdAfter` and `createdBefore` filters, and `limit` defaults to 10. `ListSigningTemplatesResponse` has `hasMore()` in place of `getPagination()`.

### Removed

- The `SigningTemplatePagination` DTO.
- `getPage()` and `getButtonValue()` on `SigningTemplateFieldOptionResponse`. The API no longer returns them, and an option has a label and a value.

### Fixed

- `updateRecipient()` and `updateBranding()` send an empty `metadata` array as an empty JSON object, so `'metadata' => array()` clears the stored metadata and is no longer refused.
- `createEnvelope()` and `createRecipient()` send an empty `metadata` array as an empty JSON object, so `'metadata' => array()` is no longer refused.
- `generatePdf()`, `flattenPdf()`, `compressPdf()`, `protectPdf()`, `addFormFields()` and `uploadFile()` with a `url` do the same for an empty `metadata` array.

## [1.0.0] - 2026-08-03

### Added

- `addFormFields()` to add interactive form fields to a PDF.
- `deleteDocument()` to permanently delete a stored document.
- Webhook management: `createWebhook()`, `getWebhook()`, `deleteWebhook()`, plus the
  `WebhookResponse` DTO and `WebhookStatus` / `WebhookEventType` enums.
- `fieldNames` option on `flattenPdf()` to flatten specific fields only.
- Recipient reminder fields (`reminderIntervalDays`, `reminderAttempts`) on envelope recipients.
- Envelope recipient `signingLink`/`previewLink`, and field `timezone`/`source`/`userValue`/`userTimezone`.
- `EnvelopeStatus::DRAFT`, `EnvelopeDocumentStatus::EXPIRED`, `DocumentRecipientStatus::EXPIRED`.

## [0.1.0] - 2026-03-05

### Added

- Initial public SDK release with PDF generation, processing, and retrieval APIs.
- Unit and acceptance test suites.
- PHPStan static analysis configuration.

