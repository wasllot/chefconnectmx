<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Shared\GatewayFeeBearer;
use App\Domain\Shared\InvariantError;

/**
 * Reglas de negocio configurables (equivale a `rules/business-rules.ts`).
 *
 * Todas las cifras salen de la sección "Decisiones de negocio confirmadas" de la especificación. Los valores
 * pendientes de decisión (ver docs/ASSUMPTIONS.md) están marcados y se pueden cambiar sin tocar la lógica.
 * Los valores por defecto son los de los parámetros del constructor: `new BusinessRules()` == `defaults()`.
 */
final readonly class BusinessRules
{
    public function __construct(
        /** Comisión de ChefConnectMX descontada al aliado, en puntos base (1800 = 18%). */
        public int $commissionBps = 1800,
        /** Anticipación mínima para reservar. */
        public int $minLeadTimeHours = 48,
        /** Plazo normal del aliado para aceptar y del comensal para pagar. */
        public int $responseWindowHours = 24,
        /** Si el evento está a menos de estas horas, rige la ventana urgente. */
        public int $urgentThresholdHours = 72,
        /** Ventana urgente (aceptar y pagar) para eventos cercanos. */
        public int $urgentWindowHours = 6,
        /** Horas tras el servicio para liquidar al aliado (si no hay reclamación abierta). */
        public int $payoutDelayHours = 48,
        /** Horas tras terminar el servicio durante las cuales se puede reclamar. */
        public ClaimWindowHours $claimWindowHours = new ClaimWindowHours,
        public CancellationRules $cancellation = new CancellationRules,
        /** Paquetes activos que debe tener un aliado para publicar (mínimo y máximo). */
        public IntRange $packages = new IntRange(3, 4),
        public AllyRules $ally = new AllyRules,
        /**
         * PENDIENTE DE DECISIÓN (spec: "Comisión de Mercado Pago en una reserva sin cancelación").
         * Supuesto vigente: la absorbe ChefConnectMX (`Platform`). Solo admite `Platform` o `Ally`. Configurable.
         */
        public GatewayFeeBearer $gatewayFeeOnFulfilledBooking = GatewayFeeBearer::Platform,
        /**
         * Días hábiles que tarda en verse un reembolso de Mercado Pago en la tarjeta o cuenta del comensal (P-03). Es
         * informativo: no interviene en ningún cálculo; fija expectativas en la Garantía y en la reserva. Configurable.
         */
        public IntRange $refundProcessingBusinessDays = new IntRange(5, 10),
        /** Recordatorios y check-in del día del evento (F5, A-04). */
        public OperationsRules $operations = new OperationsRules,
    ) {
        if ($gatewayFeeOnFulfilledBooking === GatewayFeeBearer::Diner) {
            throw new InvariantError('gatewayFeeOnFulfilledBooking solo admite platform o ally');
        }
    }

    public static function defaults(): self
    {
        return new self;
    }

    /**
     * Reglas por defecto con los ajustes que vengan de la configuración (`config/chefconnect.php`).
     * `null` (o cadena vacía) = valor por defecto. Equivale a `createBusinessRules` con esos dos ajustes.
     *
     * @param  array<string, mixed>  $operations  Ajustes de `operations` (`reminderHours`, `checkInOpensMinutesBefore`…); vacío = por defecto.
     */
    public static function create(?int $commissionBps = null, ?string $gatewayFeeOnFulfilledBooking = null, array $operations = []): self
    {
        $overrides = [];
        if ($commissionBps !== null) {
            $overrides['commissionBps'] = $commissionBps;
        }
        if ($gatewayFeeOnFulfilledBooking !== null && $gatewayFeeOnFulfilledBooking !== '') {
            $overrides['gatewayFeeOnFulfilledBooking'] = $gatewayFeeOnFulfilledBooking;
        }
        $operations = array_filter($operations, static fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);
        if ($operations !== []) {
            $overrides['operations'] = $operations;
        }

        return self::fromOverrides($overrides);
    }

    /**
     * Combina las reglas por defecto con ajustes parciales (el `createBusinessRules(overrides)` del TS).
     * Las claves son los nombres de las propiedades; las secciones anidadas son arreglos:
     * `['minLeadTimeHours' => 24, 'cancellation' => ['partialRefundBps' => 4000], 'ally' => ['bioWords' => ['min' => 50]]]`.
     * Una clave desconocida o un tipo equivocado lanza `InvariantError` (un error de configuración no debe pasar callado).
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function fromOverrides(array $overrides = []): self
    {
        $base = self::defaults();

        self::assertKnownKeys($overrides, [
            'commissionBps', 'minLeadTimeHours', 'responseWindowHours', 'urgentThresholdHours', 'urgentWindowHours',
            'payoutDelayHours', 'claimWindowHours', 'cancellation', 'packages', 'ally', 'gatewayFeeOnFulfilledBooking',
            'operations',
            'refundProcessingBusinessDays',
        ], 'reglas');
        $refundDays = self::section($overrides, 'refundProcessingBusinessDays', ['min', 'max']);

        $claims = self::section($overrides, 'claimWindowHours', ['noncompliance', 'health', 'damage']);
        $cancellation = self::section($overrides, 'cancellation', [
            'fullRefundMoreThanDays', 'partialRefundMoreThanDays', 'partialRefundBps', 'rescheduleWindowMonths',
        ]);
        $packages = self::section($overrides, 'packages', ['min', 'max']);
        $ally = self::section($overrides, 'ally', ['minExperienceYears', 'bioWords', 'minGalleryPhotos', 'warningsBeforeRemoval']);
        $bioWords = self::section($ally, 'bioWords', ['min', 'max']);
        $operations = self::section($overrides, 'operations', [
            'reminderHours', 'attendanceReminderHours', 'checkInOpensMinutesBefore', 'checkInClosesMinutesAfter',
            'attendanceAlertHours',
        ]);
        $attendanceReminderHours = self::int($operations, 'attendanceReminderHours', $base->operations->attendanceReminderHours);

        return new self(
            commissionBps: self::int($overrides, 'commissionBps', $base->commissionBps),
            minLeadTimeHours: self::int($overrides, 'minLeadTimeHours', $base->minLeadTimeHours),
            responseWindowHours: self::int($overrides, 'responseWindowHours', $base->responseWindowHours),
            urgentThresholdHours: self::int($overrides, 'urgentThresholdHours', $base->urgentThresholdHours),
            urgentWindowHours: self::int($overrides, 'urgentWindowHours', $base->urgentWindowHours),
            payoutDelayHours: self::int($overrides, 'payoutDelayHours', $base->payoutDelayHours),
            claimWindowHours: new ClaimWindowHours(
                noncompliance: self::int($claims, 'noncompliance', $base->claimWindowHours->noncompliance),
                health: self::int($claims, 'health', $base->claimWindowHours->health),
                damage: self::int($claims, 'damage', $base->claimWindowHours->damage),
            ),
            cancellation: new CancellationRules(
                fullRefundMoreThanDays: self::int($cancellation, 'fullRefundMoreThanDays', $base->cancellation->fullRefundMoreThanDays),
                partialRefundMoreThanDays: self::int($cancellation, 'partialRefundMoreThanDays', $base->cancellation->partialRefundMoreThanDays),
                partialRefundBps: self::int($cancellation, 'partialRefundBps', $base->cancellation->partialRefundBps),
                rescheduleWindowMonths: self::int($cancellation, 'rescheduleWindowMonths', $base->cancellation->rescheduleWindowMonths),
            ),
            packages: new IntRange(
                min: self::int($packages, 'min', $base->packages->min),
                max: self::int($packages, 'max', $base->packages->max),
            ),
            ally: new AllyRules(
                minExperienceYears: self::int($ally, 'minExperienceYears', $base->ally->minExperienceYears),
                bioWords: new IntRange(
                    min: self::int($bioWords, 'min', $base->ally->bioWords->min),
                    max: self::int($bioWords, 'max', $base->ally->bioWords->max),
                ),
                minGalleryPhotos: self::int($ally, 'minGalleryPhotos', $base->ally->minGalleryPhotos),
                warningsBeforeRemoval: self::int($ally, 'warningsBeforeRemoval', $base->ally->warningsBeforeRemoval),
            ),
            gatewayFeeOnFulfilledBooking: self::gatewayFeeBearer($overrides, $base->gatewayFeeOnFulfilledBooking),
            refundProcessingBusinessDays: new IntRange(
                min: self::int($refundDays, 'min', $base->refundProcessingBusinessDays->min),
                max: self::int($refundDays, 'max', $base->refundProcessingBusinessDays->max),
            ),
            operations: new OperationsRules(
                reminderHours: self::intList($operations, 'reminderHours', $base->operations->reminderHours),
                attendanceReminderHours: $attendanceReminderHours,
                checkInOpensMinutesBefore: self::int($operations, 'checkInOpensMinutesBefore', $base->operations->checkInOpensMinutesBefore),
                checkInClosesMinutesAfter: self::int($operations, 'checkInClosesMinutesAfter', $base->operations->checkInClosesMinutesAfter),
                // Sin ajuste propio, el aviso por defecto no puede quedar antes de un recordatorio de asistencia más corto.
                attendanceAlertHours: self::int($operations, 'attendanceAlertHours', min($base->operations->attendanceAlertHours, $attendanceReminderHours)),
            ),
        );
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  list<string>  $allowed
     */
    private static function assertKnownKeys(array $source, array $allowed, string $path): void
    {
        $unknown = array_diff(array_keys($source), $allowed);
        if ($unknown !== []) {
            throw new InvariantError("Ajuste de {$path} desconocido: ".implode(', ', $unknown), ['unknown' => array_values($unknown)]);
        }
    }

    /**
     * @param  array<string, mixed>  $source
     * @param  list<string>  $allowed
     * @return array<string, mixed>
     */
    private static function section(array $source, string $key, array $allowed): array
    {
        $value = $source[$key] ?? [];
        if (! is_array($value)) {
            throw new InvariantError("El ajuste {$key} debe ser un arreglo");
        }
        /** @var array<string, mixed> $value */
        self::assertKnownKeys($value, $allowed, $key);

        return $value;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private static function int(array $source, string $key, int $default): int
    {
        $value = $source[$key] ?? null;
        if ($value === null) {
            return $default;
        }
        if (! is_int($value)) {
            throw new InvariantError("El ajuste {$key} debe ser un entero", ['key' => $key]);
        }

        return $value;
    }

    /**
     * Lista de enteros (p. ej. los tramos de recordatorio).
     *
     * @param  array<string, mixed>  $source
     * @param  list<int>  $default
     * @return list<int>
     */
    private static function intList(array $source, string $key, array $default): array
    {
        $value = $source[$key] ?? null;
        if ($value === null) {
            return $default;
        }
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvariantError("El ajuste {$key} debe ser una lista de enteros", ['key' => $key]);
        }
        $list = [];
        foreach ($value as $item) {
            if (! is_int($item)) {
                throw new InvariantError("El ajuste {$key} debe ser una lista de enteros", ['key' => $key]);
            }
            $list[] = $item;
        }

        return $list;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private static function gatewayFeeBearer(array $source, GatewayFeeBearer $default): GatewayFeeBearer
    {
        $value = $source['gatewayFeeOnFulfilledBooking'] ?? null;
        if ($value === null) {
            return $default;
        }
        $bearer = $value instanceof GatewayFeeBearer ? $value : (is_string($value) ? GatewayFeeBearer::tryFrom($value) : null);
        if ($bearer === null || $bearer === GatewayFeeBearer::Diner) {
            throw new InvariantError('gatewayFeeOnFulfilledBooking solo admite platform o ally');
        }

        return $bearer;
    }
}
