import type { AllyDocumentType, PublishIssue } from '@/domain/ally/ally-profile';
import type { AllyType, DishCategory } from '@/domain/ally/ally-type';
import type { BookingSelection, BookingStatus, InvoiceData } from '@/domain/booking/booking';
import type {
  CancellationOutcome,
  CancellationParty,
  CancellationReason,
} from '@/domain/booking/cancellation';
import type { ClaimType } from '@/domain/booking/claims';
import type { Allergen, AllergySeverity } from '@/domain/booking/operations';
import type { WeeklyWindow } from '@/domain/catalog/availability';
import type { CourseMode } from '@/domain/catalog/menu-package';
import type { PackageInclusionMap } from '@/domain/catalog/package-inclusions';
import type { Money } from '@/domain/shared/money';
import type { Result } from '@/domain/shared/result';
import type {
  AllyId,
  BookingId,
  Locale,
  LocalizedText,
  PackageId,
  UserId,
  ZoneId,
} from '@/domain/shared/types';
import type { Actor } from './actor';
import type { UploadedFile } from './uploads';

/**
 * Contratos de los casos de uso que invoca la web (Server Actions). Las reglas de negocio viven en la API de Laravel
 * (`backend/`): aquí solo se declara qué entra y qué sale de cada operación. La implementación es el adaptador HTTP
 * (`src/infrastructure/api/api-use-cases.ts`), que llama al endpoint de docs/API.md y devuelve el mismo `Result`.
 *
 * Quién actúa (`actor`, `dinerId`) lo toma la API del token de la sesión; la web lo pasa para dejar claro en nombre de
 * quién se invoca, y para que las pruebas puedan comprobarlo.
 */
interface UseCase<I, O> {
  execute(input: I): Promise<Result<O>>;
}

// ---- Reservas ---------------------------------------------------------------------------------

export interface SubmitBookingRequestInput {
  readonly dinerId: UserId;
  readonly allyId: AllyId;
  readonly packageId: PackageId;
  readonly zoneId: ZoneId;
  readonly startsAt: Date;
  readonly address: string;
  readonly guests: number;
  readonly selections: readonly BookingSelection[];
  readonly dietaryRestrictions: string | null;
  readonly hasHealthRestrictions: boolean;
  /** Consentimiento expreso para compartir datos de salud con el aliado. */
  readonly healthConsent: boolean;
  readonly notes: string | null;
  readonly invoice: InvoiceData | null;
  readonly acceptedTerms: boolean;
  /** Alérgenos de la lista cerrada (P-05); con alérgenos se exige el consentimiento de salud. */
  readonly allergens: readonly Allergen[];
  /** `none` sin alérgenos; `mild` o `severe` con ellos. */
  readonly allergySeverity: AllergySeverity;
}

export interface SubmitBookingRequestOutput {
  readonly bookingId: BookingId;
  readonly folio: string;
}

export interface AcceptBookingRequestInput {
  readonly bookingId: BookingId;
  readonly actor: Actor;
  /** Con alérgenos, el aliado confirma expresamente que puede atenderlos (si no: `allergies_not_confirmed`). */
  readonly allergiesConfirmed?: boolean;
}

export interface RejectBookingRequestInput {
  readonly bookingId: BookingId;
  readonly actor: Actor;
  readonly reason?: string | null;
}

export interface CancelBookingInput {
  readonly bookingId: BookingId;
  readonly actor: Actor;
  readonly reason: CancellationReason;
  /** Solo el administrador: en nombre de quién se cancela (de eso depende el reembolso). */
  readonly onBehalfOf?: CancellationParty;
}

export interface CancelBookingOutput {
  readonly outcome: CancellationOutcome;
  readonly status: BookingStatus;
}

export interface RescheduleBookingInput {
  readonly bookingId: BookingId;
  readonly actor: Actor;
  readonly newStartsAt: Date;
}

// ---- Reseñas y reclamaciones ----------------------------------------------------------------

export interface SubmitReviewInput {
  readonly bookingId: BookingId;
  readonly actor: Actor;
  readonly rating: number;
  readonly comment: string | null;
}

export interface ModerateReviewInput {
  readonly reviewId: string;
  readonly visible: boolean;
  readonly actor: Actor;
}

export interface OpenClaimInput {
  readonly bookingId: BookingId;
  readonly actor: Actor;
  readonly type: ClaimType;
  readonly description: string;
  readonly evidencePaths?: readonly string[];
}

export interface ResolveClaimInput {
  readonly claimId: string;
  readonly actor: Actor;
  readonly resolution: string;
}

// ---- Movimientos de dinero (administrador) ----------------------------------------------------

export interface ExecuteRefundInput {
  readonly refundId: string;
  readonly actor: Actor;
}

export interface CreateManualRefundInput {
  readonly bookingId: BookingId;
  readonly paymentId: string;
  readonly amount: Money;
  readonly reason: string;
  readonly actor: Actor;
}

export interface RegisterPayoutInput {
  readonly allyId: AllyId;
  readonly bookingIds: readonly BookingId[];
  readonly transferReference: string;
  readonly actor: Actor;
  /** Fecha en que se hizo la transferencia (por omisión, ahora). */
  readonly paidAt?: Date;
}

export interface RegisterPayoutOutput {
  readonly payoutId: string;
  readonly gross: Money;
  readonly deductions: Money;
  readonly net: Money;
}

// ---- Alta y moderación de aliados ------------------------------------------------------------

export interface SubmitAllyApplicationInput {
  readonly actor: Actor;
  readonly type: AllyType;
  readonly displayName: string;
  readonly yearsOfExperience: number;
  readonly languages: readonly string[];
  readonly transport: string | null;
  readonly certifications: string | null;
  readonly curp: string;
  readonly rfc: string;
  /** INE, comprobante de domicilio, CV, fotografía profesional y constancia de situación fiscal. */
  readonly files: Partial<Record<AllyDocumentType, UploadedFile>>;
}

export interface ReviewAllyApplicationInput {
  readonly allyId: AllyId;
  readonly actor: Actor;
  readonly decision: 'approve' | 'reject';
  /** Obligatorio al rechazar: se le comunica al aliado. */
  readonly note?: string | null;
}

export interface RecordExternalContractingWarningInput {
  readonly allyId: AllyId;
  readonly actor: Actor;
  readonly reason: string;
}

export interface SetAllyVisibilityInput {
  readonly allyId: AllyId;
  readonly visible: boolean;
  readonly actor: Actor;
}

// ---- Panel del aliado (estudio) ---------------------------------------------------------------

/** Lista de verificación para publicar el perfil: la calcula la API y se muestra en el panel del aliado. */
export interface StudioReadiness {
  readonly issues: readonly PublishIssue[];
  /** Paquetes activos mal armados (tiempos sin platillos, escalones con huecos…). */
  readonly invalidPackages: readonly string[];
  readonly ready: boolean;
}

/** Las operaciones que pueden dejar incompleto el perfil lo despublican; la web lo avisa. */
export interface UnpublishedFlag {
  readonly unpublished: boolean;
}

export interface UpdateAllyProfileInput {
  readonly actor: Actor;
  /** Idioma en el que el aliado está escribiendo (el otro se traduce si queda vacío). */
  readonly sourceLocale: Locale;
  readonly headline: LocalizedText;
  readonly bio: LocalizedText;
  readonly languages: readonly string[];
  readonly transport: string | null;
  readonly certifications: string | null;
  readonly specialConditions: string | null;
  readonly maxEventsPerWeek: number;
  readonly zoneIds: readonly string[];
  readonly cuisineIds: readonly string[];
  readonly retranslate?: boolean;
}

export interface SetPayoutAccountInput {
  readonly actor: Actor;
  readonly clabe: string;
}

export interface SaveDishInput {
  readonly actor: Actor;
  readonly sourceLocale: Locale;
  readonly dishId: string | null;
  readonly category: DishCategory;
  readonly name: LocalizedText;
  readonly description: LocalizedText;
  readonly retranslate?: boolean;
}

export interface ArchiveDishInput {
  readonly actor: Actor;
  readonly dishId: string;
}

export interface SavePackageInput {
  readonly actor: Actor;
  readonly sourceLocale: Locale;
  readonly packageId: string | null;
  readonly name: LocalizedText;
  readonly description: LocalizedText;
  readonly pairing: LocalizedText;
  readonly includedEquipment: LocalizedText;
  readonly durationMinutes: number;
  readonly minGuests: number;
  readonly maxGuests: number;
  readonly courses: ReadonlyArray<{
    readonly name: LocalizedText;
    readonly mode: CourseMode;
    readonly chooseCount: number | null;
    readonly dishIds: readonly string[];
  }>;
  readonly tiers: ReadonlyArray<{
    readonly minGuests: number;
    readonly maxGuests: number;
    readonly priceCents: number;
  }>;
  readonly retranslate?: boolean;
  /** «Qué incluye / qué no» (P-01). Sin él, la API conserva lo del paquete (o el reparto estándar si es nuevo). */
  readonly inclusions?: PackageInclusionMap;
  /** Nota libre sobre lo que incluye. Sin ella, la API conserva la actual. */
  readonly inclusionsNote?: LocalizedText;
}

export interface ArchivePackageInput {
  readonly actor: Actor;
  readonly packageId: string;
}

export interface SaveAvailabilityInput {
  readonly actor: Actor;
  readonly windows: readonly WeeklyWindow[];
  readonly blockedDates: readonly string[];
}

export interface UploadPhotoInput {
  readonly actor: Actor;
  readonly file: UploadedFile;
}

export interface RemoveGalleryPhotoInput {
  readonly actor: Actor;
  readonly path: string;
}

export interface ActorOnlyInput {
  readonly actor: Actor;
}

/** Los casos de uso que invoca la web. Los que dispara un sistema externo (webhook de pago, cron) son de Laravel. */
export interface WebUseCases {
  readonly submitBookingRequest: UseCase<SubmitBookingRequestInput, SubmitBookingRequestOutput>;
  readonly acceptBookingRequest: UseCase<AcceptBookingRequestInput, void>;
  readonly rejectBookingRequest: UseCase<RejectBookingRequestInput, void>;
  readonly cancelBooking: UseCase<CancelBookingInput, CancelBookingOutput>;
  readonly rescheduleBooking: UseCase<RescheduleBookingInput, void>;
  readonly submitReview: UseCase<SubmitReviewInput, void>;
  readonly moderateReview: UseCase<ModerateReviewInput, void>;
  readonly openClaim: UseCase<OpenClaimInput, { readonly claimId: string }>;
  readonly resolveClaim: UseCase<ResolveClaimInput, void>;
  /** Ejecuta en la pasarela un reembolso pendiente. Es seguro reintentar: la API usa el id como llave de idempotencia. */
  readonly executeRefund: UseCase<ExecuteRefundInput, void>;
  readonly createManualRefund: UseCase<CreateManualRefundInput, { readonly refundId: string }>;
  readonly registerPayout: UseCase<RegisterPayoutInput, RegisterPayoutOutput>;
  readonly submitAllyApplication: UseCase<SubmitAllyApplicationInput, { readonly allyId: AllyId }>;
  readonly reviewAllyApplication: UseCase<ReviewAllyApplicationInput, void>;
  readonly recordExternalContractingWarning: UseCase<
    RecordExternalContractingWarningInput,
    { readonly removed: boolean }
  >;
  /** La web no usa el valor de éxito (la API responde sin cuerpo): solo importa si salió bien o el código de error. */
  readonly setAllyVisibility: UseCase<SetAllyVisibilityInput, unknown>;
  readonly updateAllyProfile: UseCase<UpdateAllyProfileInput, UnpublishedFlag>;
  readonly setPayoutAccount: UseCase<SetPayoutAccountInput, void>;
  readonly saveDish: UseCase<SaveDishInput, { readonly dishId: string }>;
  readonly archiveDish: UseCase<ArchiveDishInput, UnpublishedFlag>;
  readonly savePackage: UseCase<SavePackageInput, { readonly packageId: string }>;
  readonly archivePackage: UseCase<ArchivePackageInput, UnpublishedFlag>;
  readonly saveAvailability: UseCase<SaveAvailabilityInput, UnpublishedFlag>;
  readonly addGalleryPhoto: UseCase<UploadPhotoInput, { readonly path: string }>;
  readonly removeGalleryPhoto: UseCase<RemoveGalleryPhotoInput, UnpublishedFlag>;
  readonly setAvatar: UseCase<UploadPhotoInput, { readonly path: string }>;
  readonly publishAllyProfile: UseCase<ActorOnlyInput, void>;
  readonly unpublishAllyProfile: UseCase<ActorOnlyInput, void>;
}
