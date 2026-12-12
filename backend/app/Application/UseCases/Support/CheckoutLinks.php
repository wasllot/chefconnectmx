<?php

declare(strict_types=1);

namespace App\Application\UseCases\Support;

use App\Domain\Shared\Locale;

/** Enlaces que la pasarela necesita para avisar y devolver al comensal. La implementación (con `route()`/`config()`) vive en Http o Providers. */
interface CheckoutLinks
{
    /** URL a la que la pasarela envía el webhook de pago. */
    public function notificationUrl(): string;

    /**
     * A dónde regresa la pasarela al comensal según el resultado del pago, en el idioma de la interfaz.
     *
     * @return array{success: string, failure: string, pending: string}
     */
    public function returnUrls(string $folio, Locale $locale): array;
}
