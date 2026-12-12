<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Csv\Csv;
use App\Application\ReadModels\Panels\AdminAllyRow;
use App\Application\ReadModels\Panels\AdminBookingRow;
use App\Application\ReadModels\Panels\AdminClaimRow;
use App\Application\ReadModels\Panels\AdminPayoutRow;
use App\Application\ReadModels\Panels\AdminRefundRow;
use App\Application\ReadModels\Panels\AdminReviewRow;
use App\Application\ReadModels\Panels\AdminTable;
use App\Application\ReadModels\Panels\AdminUserRow;
use App\Application\ReadModels\Panels\AuditRow;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use DateTimeImmutable;

/**
 * Exportaciones CSV de las tablas del administrador: montos en pesos con dos decimales (aritmética entera), fechas en hora local
 * de México (`2027-01-10 12:00`), celdas protegidas contra fórmulas (`Csv`). Sin BOM: lo antepone quien responde el archivo.
 */
final class AdminTableCsv
{
    /** @param  list<object>  $rows */
    public static function of(AdminTable $table, array $rows): string
    {
        $lines = [self::header($table)];
        foreach ($rows as $row) {
            $lines[] = self::line($row);
        }

        return Csv::toCsv($lines);
    }

    /** @return list<string> */
    private static function header(AdminTable $table): array
    {
        return match ($table) {
            AdminTable::Bookings => ['folio', 'estado', 'creada', 'inicio', 'fin', 'invitados', 'total_mxn', 'comision_mxn', 'neto_aliado_mxn',
                'comensal', 'correo_comensal', 'aliado', 'tipo_aliado', 'paquete', 'zona', 'pagada', 'cancelada', 'cancelada_por',
                'reclamacion_abierta', 'resena'],
            AdminTable::Allies => ['id', 'nombre', 'slug', 'tipo', 'estado', 'publicado', 'correo', 'telefono', 'zonas', 'avisos',
                'clabe_registrada', 'calificacion', 'resenas', 'reservas', 'realizadas', 'tasa_aceptacion', 'alta', 'aprobado', 'publicado_en'],
            AdminTable::Users => ['id', 'nombre', 'correo', 'telefono', 'rol', 'idioma', 'correo_verificado', 'alta', 'aliado_id', 'reservas'],
            AdminTable::Refunds => ['id', 'folio', 'comensal', 'aliado', 'monto_mxn', 'cargo_aliado_mxn', 'motivo', 'estado', 'cancelada_por',
                'comision_pasarela_la_paga', 'creado', 'ejecutado', 'ejecutado_por'],
            AdminTable::Payouts => ['id', 'aliado', 'monto_mxn', 'fecha_pago', 'referencia_transferencia', 'folios', 'registrado_por'],
            AdminTable::Claims => ['id', 'folio', 'tipo', 'estado', 'abierta_por', 'aliado', 'descripcion', 'resolucion', 'creada',
                'resuelta', 'resuelta_por'],
            AdminTable::Reviews => ['id', 'folio', 'aliado', 'autor', 'calificacion', 'comentario', 'visible', 'creada'],
            AdminTable::Audit => ['id', 'fecha', 'actor', 'rol', 'accion', 'entidad', 'entidad_id', 'detalle'],
        };
    }

    /** @return list<string|int> */
    private static function line(object $row): array
    {
        return match (true) {
            $row instanceof AdminBookingRow => [
                $row->folio, $row->status->value, self::date($row->createdAt), self::date($row->startsAt), self::date($row->endsAt),
                $row->guests, self::pesos($row->total), self::pesos($row->commission), self::pesos($row->allyPayout),
                $row->dinerName, $row->dinerEmail, $row->allyName, $row->allyType->value, $row->packageName->es, $row->zoneName,
                self::date($row->paidAt), self::date($row->cancelledAt), $row->cancelledBy ?? '', self::yesNo($row->hasOpenClaim),
                self::yesNo($row->hasReview),
            ],
            $row instanceof AdminAllyRow => [
                $row->allyId, $row->displayName, $row->slug, $row->type->value, $row->status->value, self::yesNo($row->publishedAt !== null),
                $row->email, $row->phone, implode(' | ', $row->zones), $row->warnings, self::yesNo($row->hasPayoutAccount),
                self::number($row->rating), $row->reviews, $row->requests, $row->completed, self::number($row->acceptanceRate),
                self::date($row->createdAt), self::date($row->approvedAt), self::date($row->publishedAt),
            ],
            $row instanceof AdminUserRow => [
                $row->id, $row->fullName, $row->email, $row->phone, $row->role->value, $row->locale, self::yesNo($row->emailVerified),
                self::date($row->createdAt), $row->allyId ?? '', $row->bookings,
            ],
            $row instanceof AdminRefundRow => [
                $row->id, $row->folio, $row->dinerName, $row->allyName, self::pesos($row->amount), self::pesos($row->allyCharge), $row->reason,
                $row->status->value, $row->cancelledBy ?? '', $row->gatewayFeeBorneBy ?? '', self::date($row->createdAt),
                self::date($row->executedAt), $row->executedByName ?? '',
            ],
            $row instanceof AdminPayoutRow => [
                $row->id, $row->allyName, self::pesos($row->amount), self::date($row->paidAt), $row->transferReference,
                implode(' ', $row->folios), $row->registeredByName ?? '',
            ],
            $row instanceof AdminClaimRow => [
                $row->id, $row->folio, $row->type->value, $row->status->value, $row->openedByName, $row->allyName, $row->description,
                $row->resolution ?? '', self::date($row->createdAt), self::date($row->resolvedAt), $row->resolvedByName ?? '',
            ],
            $row instanceof AdminReviewRow => [
                $row->id, $row->folio, $row->allyName, $row->reviewerName, $row->rating, $row->comment ?? '', self::yesNo($row->visible),
                self::date($row->createdAt),
            ],
            $row instanceof AuditRow => [
                $row->id, self::date($row->createdAt), $row->actor->fullName ?? '', $row->actor?->role->value ?? '', $row->action, $row->entity,
                $row->entityId ?? '', (string) json_encode((object) $row->detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ],
            default => [],
        };
    }

    /** Fecha y hora local de México (`2027-01-10 12:00`); vacío si no hay. */
    public static function date(?DateTimeImmutable $value): string
    {
        return $value === null ? '' : $value->setTimezone(MexicoTime::zone())->format('Y-m-d H:i');
    }

    /** Pesos con dos decimales (`6396.00`, `-0.05`) calculados con enteros, sin flotantes. */
    public static function pesos(Money $amount): string
    {
        $absolute = abs($amount->cents);

        return ($amount->isNegative() ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function yesNo(bool $value): string
    {
        return $value ? 'sí' : 'no';
    }

    private static function number(?float $value): string
    {
        return $value === null ? '' : (string) $value;
    }
}
