<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/**
 * Conceptos estándar de «qué incluye / qué no» de un paquete (P-01). Lista CERRADA: cada paquete dice, para cada concepto, si
 * va incluido en el precio publicado o no. El orden de los casos es el orden en que se muestran.
 *
 * «No incluido» significa que el aliado no lo pone en este paquete: lo aporta el anfitrión o se arregla aparte (la plataforma
 * solo cobra el total del paquete; nunca suma extras).
 */
enum PackageInclusion: string
{
    /** Compras e ingredientes del menú. */
    case Groceries = 'groceries';
    /** Preparación y servicio en el lugar del evento. */
    case OnsiteService = 'onsite_service';
    /** Limpieza de la cocina al terminar. */
    case KitchenCleanup = 'kitchen_cleanup';
    /** Equipo de cocina (o de barra) que trae el aliado. */
    case CookingEquipment = 'cooking_equipment';
    /** Vajilla y cristalería. */
    case Tableware = 'tableware';
    /** Bebidas (vino, cocteles, refrescos…). */
    case Beverages = 'beverages';
    /** Personal de servicio (meseros) además del aliado. */
    case ServingStaff = 'serving_staff';
    /** Propina. */
    case Gratuity = 'gratuity';
    /** IVA, si aplica (p. ej. si se pide factura). */
    case Vat = 'vat';
}
