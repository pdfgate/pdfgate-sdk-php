<?php

declare(strict_types=1);

namespace PdfGate\Type;

/**
 * Centralized PHPStan type aliases used across the SDK.
 *
 * @phpstan-type MarginPayload array{
 *   top?: string,
 *   bottom?: string,
 *   left?: string,
 *   right?: string
 * }
 * @phpstan-type ClickSelectorChainPayload array{
 *   selectors: list<string>
 * }
 * @phpstan-type ClickSelectorChainSetupPayload array{
 *   ignoreFailingChains: bool,
 *   chains: list<ClickSelectorChainPayload>
 * }
 * @phpstan-type GeneratePdfPageSizeType 'a0'|'a1'|'a2'|'a3'|'a4'|'a5'|'a6'|'ledger'|'tabloid'|'legal'|'letter'
 * @phpstan-type GeneratePdfOrientation 'portrait'|'landscape'
 * @phpstan-type GeneratePdfEmulateMediaType 'screen'|'print'
 * @phpstan-type ProtectPdfAlgorithm 'AES256'|'AES128'
 * @phpstan-type GeneratePdfRequestPayload array{
 *   html?: string,
 *   url?: string,
 *   preSignedUrlExpiresIn?: int,
 *   pageSizeType?: GeneratePdfPageSizeType,
 *   width?: float|int,
 *   height?: float|int,
 *   orientation?: GeneratePdfOrientation,
 *   header?: string,
 *   footer?: string,
 *   margin?: MarginPayload,
 *   timeout?: int,
 *   javascript?: string,
 *   css?: string,
 *   emulateMediaType?: GeneratePdfEmulateMediaType,
 *   waitForSelector?: string,
 *   clickSelector?: string,
 *   clickSelectorChainSetup?: ClickSelectorChainSetupPayload,
 *   waitForNetworkIdle?: bool,
 *   delay?: int,
 *   loadImages?: bool,
 *   scale?: float|int,
 *   pageRanges?: string,
 *   printBackground?: bool,
 *   userAgent?: string,
 *   httpHeaders?: array<string,mixed>,
 *   authentication?: array<string,mixed>,
 *   viewport?: array<string,mixed>,
 *   enableFormFields?: bool,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type UploadFileRequestPayload array{
 *   file?: \CURLFile,
 *   url?: string,
 *   preSignedUrlExpiresIn?: int,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type FlattenPdfRequestPayload array{
 *   documentId: string,
 *   fieldNames?: list<string>,
 *   preSignedUrlExpiresIn?: int,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type FieldOverridePayload array{
 *   options?: list<string>,
 *   height?: int,
 *   width?: int,
 *   role?: string,
 *   fontSize?: float|int,
 *   autoFill?: bool,
 *   optional?: bool,
 *   description?: string
 * }
 * @phpstan-type ManualFormFieldPayload array{
 *   name: string,
 *   type: string,
 *   page: int,
 *   height: int,
 *   width: int,
 *   x: float|int,
 *   y: float|int,
 *   value?: string,
 *   options?: list<string>,
 *   role?: string,
 *   fontSize?: float|int,
 *   autoFill?: bool,
 *   optional?: bool,
 *   description?: string
 * }
 * @phpstan-type AddFormFieldsRequestPayload array{
 *   documentId: string,
 *   fieldOverrides?: array<string,FieldOverridePayload>,
 *   fields?: list<ManualFormFieldPayload>,
 *   preSignedUrlExpiresIn?: int,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type CreateWebhookRequestPayload array{
 *   url: string,
 *   eventTypes: list<string>,
 *   description?: string
 * }
 * @phpstan-type ListWebhooksQueryPayload array{
 *   limit?: int,
 *   startingAfter?: string,
 *   createdAfter?: ListDate,
 *   createdBefore?: ListDate,
 *   status?: list<string>,
 *   eventType?: list<string>,
 *   url?: string
 * }
 * @phpstan-type CompressPdfRequestPayload array{
 *   documentId: string,
 *   linearize?: bool,
 *   preSignedUrlExpiresIn?: int,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type ProtectPdfRequestPayload array{
 *   documentId: string,
 *   algorithm?: ProtectPdfAlgorithm,
 *   userPassword?: string,
 *   ownerPassword?: string,
 *   disablePrint?: bool,
 *   disableCopy?: bool,
 *   disableEditing?: bool,
 *   encryptMetadata?: bool,
 *   preSignedUrlExpiresIn?: int,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type WatermarkPdfType 'text'|'image'
 * @phpstan-type WatermarkPdfFont 'times-roman'|'times-bold'|'times-italic'|'times-bolditalic'|'helvetica'|'helvetica-bold'|'helvetica-oblique'|'helvetica-boldoblique'|'courier'|'courier-bold'|'courier-oblique'|'courier-boldoblique'
 * @phpstan-type WatermarkPdfRequestPayload array{
 *   documentId: string,
 *   type: WatermarkPdfType,
 *   text?: string,
 *   watermark?: \CURLFile,
 *   fontFile?: \CURLFile,
 *   font?: WatermarkPdfFont,
 *   fontSize?: float|int,
 *   fontColor?: string,
 *   opacity?: float,
 *   xPosition?: float|int,
 *   yPosition?: float|int,
 *   imageWidth?: float|int,
 *   imageHeight?: float|int,
 *   rotate?: float|int,
 *   preSignedUrlExpiresIn?: int,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type ExtractPdfFormDataRequestPayload array{
 *   documentId: string,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type ListDate \DateTimeInterface|string
 * @phpstan-type ListMetadataFilter array<string,string|int|float|bool>
 * @phpstan-type ListDocumentsQueryPayload array{
 *   limit?: int,
 *   startingAfter?: string,
 *   createdAfter?: ListDate,
 *   createdBefore?: ListDate,
 *   type?: list<string>,
 *   status?: list<string>,
 *   derivedFrom?: string,
 *   envelopeId?: string,
 *   metadata?: ListMetadataFilter,
 *   expiresAfter?: ListDate,
 *   expiresBefore?: ListDate
 * }
 * @phpstan-type GetDocumentQueryPayload array{
 *   preSignedUrlExpiresIn?: int
 * }
 * @phpstan-type EnvelopeRecipientPayload array{
 *   recipientId?: string,
 *   email?: string,
 *   name?: string,
 *   role?: string,
 *   reminderIntervalDays?: int,
 *   reminderAttempts?: int,
 *   embedded?: bool,
 *   signingOrder?: int,
 *   autoSign?: bool,
 *   sendSignedCopy?: bool,
 *   requestSubject?: string,
 *   requestNote?: string
 * }
 * @phpstan-type EnvelopeDocumentPayload array{
 *   sourceDocumentId: string,
 *   name: string,
 *   recipients: list<EnvelopeRecipientPayload>
 * }
 * @phpstan-type EnvelopeViewerPayload array{
 *   email: string,
 *   name: string
 * }
 * @phpstan-type CreateEnvelopeRequestPayload array{
 *   documents: list<EnvelopeDocumentPayload>,
 *   requesterName: string,
 *   metadata?: array<string,mixed>,
 *   expiresInDays?: int,
 *   brandingId?: string|null,
 *   requestSubject?: string,
 *   requestNote?: string,
 *   viewers?: list<EnvelopeViewerPayload>
 * }
 * @phpstan-type ListEnvelopesQueryPayload array{
 *   limit?: int,
 *   startingAfter?: string,
 *   createdAfter?: ListDate,
 *   createdBefore?: ListDate,
 *   status?: list<string>,
 *   source?: string,
 *   recipientEmail?: string,
 *   recipientId?: string,
 *   templateId?: string,
 *   brandingId?: string,
 *   documentId?: string,
 *   metadata?: ListMetadataFilter,
 *   completedAfter?: ListDate,
 *   completedBefore?: ListDate,
 *   expiresAfter?: ListDate,
 *   expiresBefore?: ListDate
 * }
 * @phpstan-type CreateEmbedLinkRequestPayload array{
 *   documentId: string,
 *   recipientId: string,
 *   returnUrl: string
 * }
 * @phpstan-type ChangeEnvelopeRecipientRequestPayload array{
 *   recipientId: string,
 *   documentIds?: list<string>,
 *   newRecipientId: string
 * }
 * @phpstan-type CreateRecipientRequestPayload array{
 *   email: string,
 *   name?: string,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type ListRecipientsQueryPayload array{
 *   limit?: int,
 *   startingAfter?: string,
 *   createdAfter?: ListDate,
 *   createdBefore?: ListDate,
 *   email?: string,
 *   name?: string,
 *   signatureStatus?: list<string>,
 *   envelopeId?: string,
 *   metadata?: ListMetadataFilter,
 *   lastUsedAfter?: ListDate,
 *   lastUsedBefore?: ListDate
 * }
 * @phpstan-type UpdateRecipientRequestPayload array{
 *   name?: string,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type CreateBrandingRequestPayload array{
 *   name: string,
 *   logo: \CURLFile,
 *   primaryColor?: string,
 *   isDefault?: bool,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type ListBrandingsQueryPayload array{
 *   limit?: int,
 *   startingAfter?: string,
 *   createdAfter?: ListDate,
 *   createdBefore?: ListDate,
 *   name?: string,
 *   isDefault?: bool,
 *   metadata?: ListMetadataFilter
 * }
 * @phpstan-type UpdateBrandingRequestPayload array{
 *   name?: string,
 *   logo?: \CURLFile,
 *   primaryColor?: string|null,
 *   isDefault?: bool,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type SigningTemplateDocumentPayload array{
 *   sourceDocumentId: string,
 *   name: string
 * }
 * @phpstan-type CreateSigningTemplateRequestPayload array{
 *   name: string,
 *   documents: list<SigningTemplateDocumentPayload>,
 *   metadata?: array<string,mixed>
 * }
 * @phpstan-type ListSigningTemplatesQueryPayload array{
 *   limit?: int,
 *   startingAfter?: string,
 *   createdAfter?: ListDate,
 *   createdBefore?: ListDate,
 *   name?: string,
 *   documentId?: string,
 *   role?: string,
 *   metadata?: ListMetadataFilter
 * }
 * @phpstan-type UpdateSigningTemplateRequestPayload array{
 *   name?: string,
 *   metadata?: array<string,mixed>,
 *   documents?: list<SigningTemplateDocumentPayload>
 * }
 * @phpstan-type SigningTemplateEnvelopeRecipientPayload array{
 *   role: string,
 *   recipientId?: string,
 *   email?: string,
 *   name?: string,
 *   reminderIntervalDays?: int,
 *   reminderAttempts?: int,
 *   embedded?: bool,
 *   signingOrder?: int,
 *   autoSign?: bool,
 *   sendSignedCopy?: bool,
 *   requestSubject?: string,
 *   requestNote?: string
 * }
 * @phpstan-type SigningTemplateEnvelopeDocumentPayload array{
 *   documentId: string,
 *   name?: string,
 *   recipients: list<SigningTemplateEnvelopeRecipientPayload>
 * }
 * @phpstan-type CreateSigningTemplateEnvelopeRequestPayload array{
 *   documents: list<SigningTemplateEnvelopeDocumentPayload>,
 *   requesterName: string,
 *   metadata?: array<string,mixed>,
 *   expiresInDays?: int,
 *   brandingId?: string|null,
 *   requestSubject?: string,
 *   requestNote?: string,
 *   viewers?: list<EnvelopeViewerPayload>
 * }
 */
interface Types
{
}
