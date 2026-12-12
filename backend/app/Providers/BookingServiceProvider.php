<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Ports\AuditLog;
use App\Application\Ports\BookingNotifier;
use App\Application\Ports\BookingRepository;
use App\Application\Ports\Mailer;
use App\Application\Ports\MessageTemplateRepository;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentRepository;
use App\Application\Ports\PaymentWebhookVerifier;
use App\Application\Ports\RefundRepository;
use App\Application\Ports\ReminderLog;
use App\Application\Ports\WebhookEventRepository;
use App\Application\ReadModels\AllyAvailabilityReader;
use App\Application\ReadModels\BookingQueries;
use App\Application\UseCases\Support\CheckoutLinks;
use App\Infrastructure\Mail\EmailBookingNotifier;
use App\Infrastructure\Mail\LaravelMailer;
use App\Infrastructure\Mail\Outbox;
use App\Infrastructure\Mail\OutboxTransport;
use App\Infrastructure\Payments\ConfiguredCheckoutLinks;
use App\Infrastructure\Payments\MercadoPagoGateway;
use App\Infrastructure\Payments\MercadoPagoWebhookVerifier;
use App\Infrastructure\Payments\SimulatedPaymentGateway;
use App\Infrastructure\Payments\SimulatedWebhookVerifier;
use App\Infrastructure\Persistence\MySqlAllyAvailabilityReader;
use App\Infrastructure\Persistence\MySqlAuditLog;
use App\Infrastructure\Persistence\MySqlBookingQueries;
use App\Infrastructure\Persistence\MySqlBookingRepository;
use App\Infrastructure\Persistence\MySqlMessageTemplateRepository;
use App\Infrastructure\Persistence\MySqlPaymentRepository;
use App\Infrastructure\Persistence\MySqlRefundRepository;
use App\Infrastructure\Persistence\MySqlReminderLog;
use App\Infrastructure\Persistence\MySqlWebhookEventRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

/**
 * Reservas y pagos: repositorios y lectores de reservas, pagos y reembolsos; bitácora; pasarela y verificador de webhook; enlaces de
 * pago; correo y notificaciones de reserva.
 *
 * Los enlaces de este archivo los fijó la fundación con los nombres de clase acordados en docs/BACKEND-LARAVEL.md: quien implemente
 * un adaptador crea la clase con ESE nombre (o ajusta aquí su construcción si necesita parámetros de configuración).
 */
final class BookingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BookingRepository::class, MySqlBookingRepository::class);
        $this->app->singleton(BookingQueries::class, MySqlBookingQueries::class);
        $this->app->singleton(PaymentRepository::class, MySqlPaymentRepository::class);
        $this->app->singleton(RefundRepository::class, MySqlRefundRepository::class);
        $this->app->singleton(WebhookEventRepository::class, MySqlWebhookEventRepository::class);
        $this->app->singleton(AuditLog::class, MySqlAuditLog::class);
        // Operación de reservas (F5): recordatorios por tramo, plantillas de mensaje y disponibilidad pública.
        $this->app->singleton(ReminderLog::class, MySqlReminderLog::class);
        $this->app->singleton(MessageTemplateRepository::class, MySqlMessageTemplateRepository::class);
        $this->app->singleton(AllyAvailabilityReader::class, MySqlAllyAvailabilityReader::class);

        // Pasarela real solo con PAYMENTS_DRIVER=mercadopago; en desarrollo y pruebas, la simulada.
        $this->app->singleton(PaymentGateway::class, static fn (Application $app): PaymentGateway => config('chefconnect.payments.driver') === 'mercadopago'
            ? $app->make(MercadoPagoGateway::class)
            : $app->make(SimulatedPaymentGateway::class));
        $this->app->singleton(PaymentWebhookVerifier::class, static fn (Application $app): PaymentWebhookVerifier => config('chefconnect.payments.driver') === 'mercadopago'
            ? $app->make(MercadoPagoWebhookVerifier::class)
            : $app->make(SimulatedWebhookVerifier::class));
        $this->app->singleton(CheckoutLinks::class, ConfiguredCheckoutLinks::class);

        $this->app->singleton(Mailer::class, LaravelMailer::class);
        $this->app->singleton(BookingNotifier::class, EmailBookingNotifier::class);
    }

    public function boot(): void
    {
        // Transporte de correo de desarrollo (MAIL_MAILER=outbox): guarda los correos en `outbox_messages` en lugar de enviarlos.
        Mail::extend('outbox', fn (): OutboxTransport => new OutboxTransport($this->app->make(Outbox::class)));
    }
}
