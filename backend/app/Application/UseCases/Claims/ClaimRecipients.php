<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Ports\Recipient;
use App\Application\ReadModels\BookingView;

/** Destinatarios de los avisos de una reclamación: el comensal y el aliado de la reserva (`recipients` de `claims.ts`). */
final class ClaimRecipients
{
    public static function diner(BookingView $view): Recipient
    {
        return new Recipient($view->diner->fullName, $view->diner->email, $view->diner->locale);
    }

    public static function ally(BookingView $view): Recipient
    {
        return new Recipient($view->ally->displayName, $view->ally->email, $view->ally->locale);
    }
}
