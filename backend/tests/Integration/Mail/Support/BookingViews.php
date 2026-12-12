<?php

declare(strict_types=1);

namespace Tests\Integration\Mail\Support;

use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\BookingAlly;
use App\Application\ReadModels\BookingDiner;
use App\Application\ReadModels\BookingPackageRef;
use App\Application\ReadModels\BookingView;
use App\Application\ReadModels\BookingZoneRef;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use Tests\Support\Time;
use Tests\Unit\Domain\Support\DomainBuilders;

/**
 * Reservas "vistas" (`BookingView`) con las mismas personas del escenario base (`World`): Valeria Moreno (español), Thomas Reed
 * (inglés) y la chef Mariana Ortega. Se arman en memoria: los correos no necesitan la base de datos.
 */
final class BookingViews
{
    public const FOLIO = 'CCMX-TEST0001';

    public const PHONE = '+52 322 000 0000';

    public static function valeria(): BookingDiner
    {
        return new BookingDiner('00000000-0000-4000-9000-000000000001', 'Valeria Moreno', 'valeria.moreno@example.test', self::PHONE, Locale::Es);
    }

    public static function thomas(): BookingDiner
    {
        return new BookingDiner('00000000-0000-4000-9000-000000000002', 'Thomas Reed', 'thomas.reed@example.test', self::PHONE, Locale::En);
    }

    public static function mariana(Locale $locale = Locale::Es, AllyType $type = AllyType::Chef): BookingAlly
    {
        return new BookingAlly(
            '00000000-0000-4000-9000-000000000010',
            '00000000-0000-4000-9000-000000000003',
            'Mariana Ortega',
            'mariana-ortega',
            $type,
            'mariana.ortega@example.test',
            $locale,
        );
    }

    /**
     * Solicitud recién enviada (`requested`), 30 días adelante, con 24 h para responder.
     *
     * @param  array<string, mixed>  $overrides  Propiedades de `BookingProps`.
     */
    public static function requested(array $overrides = [], ?BookingDiner $diner = null, ?BookingAlly $ally = null): BookingView
    {
        return self::view([
            'status' => BookingStatus::Requested,
            'acceptanceDeadline' => Time::hoursFromNow(24),
            'paymentDeadline' => null,
            'acceptedAt' => null,
            'paidAt' => null,
            ...$overrides,
        ], $diner, $ally);
    }

    /**
     * Solicitud aceptada con su enlace de pago (`accepted`).
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function accepted(array $overrides = [], ?BookingDiner $diner = null, ?BookingAlly $ally = null): BookingView
    {
        return self::view([
            'status' => BookingStatus::Accepted,
            'acceptanceDeadline' => Time::hoursFromNow(-1),
            'paymentDeadline' => Time::hoursFromNow(24),
            'checkoutUrl' => 'https://pay.test/checkout/'.self::FOLIO,
            'acceptedAt' => Time::now(),
            'paidAt' => null,
            ...$overrides,
        ], $diner, $ally);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function view(array $overrides = [], ?BookingDiner $diner = null, ?BookingAlly $ally = null): BookingView
    {
        return new BookingView(
            booking: DomainBuilders::aBooking(['folio' => self::FOLIO, 'startsAt' => Time::daysFromNow(30), ...$overrides]),
            diner: $diner ?? self::valeria(),
            ally: $ally ?? self::mariana(),
            package: new BookingPackageRef('00000000-0000-4000-9000-000000000020', new LocalizedText('Paquete VIP', 'VIP Package')),
            zone: new BookingZoneRef('00000000-0000-4000-9000-000000000099', 'sayulita', 'Sayulita'),
        );
    }

    public static function alternative(string $name, string $slug): AllyListItem
    {
        return new AllyListItem(
            id: '00000000-0000-4000-9000-0000000000'.substr(md5($slug), 0, 2),
            slug: $slug,
            type: AllyType::Chef,
            displayName: $name,
            headline: new LocalizedText('Cocina de autor', 'Signature cuisine'),
            avatarPath: null,
            zones: [],
            cuisines: [],
            rating: null,
            priceRange: null,
        );
    }
}
