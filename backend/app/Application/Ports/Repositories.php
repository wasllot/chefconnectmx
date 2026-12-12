<?php

declare(strict_types=1);

namespace App\Application\Ports;

/**
 * Repositorios que participan juntos en una misma transacción. Laravel lo construye por sus tipos: cada interfaz la enlaza el
 * proveedor de servicios de su área.
 */
final readonly class Repositories
{
    public function __construct(
        public BookingRepository $bookings,
        public PaymentRepository $payments,
        public RefundRepository $refunds,
        public WebhookEventRepository $webhookEvents,
        public AuditLog $audit,
        public ReviewRepository $reviews,
        public ClaimRepository $claims,
        public PayoutRepository $payouts,
        public AllyManagementRepository $allies,
        public AllyStudioRepository $studio,
        /** Contracargos (F5, M-04). */
        public Risk\DisputeRepository $disputes,
        /** Antifraude de la CLABE y retenciones de pago (F5, M-06). */
        public Risk\PayoutRiskRepository $payoutRisk,
    ) {}
}
