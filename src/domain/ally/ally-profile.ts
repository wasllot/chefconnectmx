export const ALLY_STATUSES = ['pending', 'approved', 'rejected', 'hidden', 'removed'] as const;
export type AllyStatus = (typeof ALLY_STATUSES)[number];

export type PublishIssue =
  | 'bio_too_short'
  | 'bio_too_long'
  | 'missing_gallery_photos'
  | 'package_count_out_of_range'
  | 'no_zones'
  | 'no_payout_account'
  | 'no_availability';

export const countWords = (text: string): number => text.trim().split(/\s+/).filter(Boolean).length;

export const ALLY_DOCUMENT_TYPES = [
  'ine',
  'proof_of_address',
  'cv',
  'professional_photo',
  'tax_certificate',
] as const;
export type AllyDocumentType = (typeof ALLY_DOCUMENT_TYPES)[number];
