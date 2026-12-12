<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Application\Ports\AccountNotifier;
use App\Application\Ports\AuthLinkNotifier;
use App\Application\Ports\BookingNotifier;
use App\Application\Ports\FileStorage;
use App\Application\Ports\Mailer;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentWebhookVerifier;
use App\Application\Ports\TranslationService;
use Illuminate\Contracts\Foundation\Application;

/**
 * Todos los dobles de lo externo (pasarela, webhook, correo, archivos, traductor) enlazados en el contenedor de una prueba.
 * Uso: `$fakes = ExternalFakes::bind($this->app);` en el `setUp` de la prueba (después de `parent::setUp()`), y luego afirmar
 * sobre `$fakes->notifier->types()`, `$fakes->gateway->checkouts`, etc.
 */
final readonly class ExternalFakes
{
    private function __construct(
        public FakeGateway $gateway,
        public FakeWebhookVerifier $verifier,
        public RecordingNotifier $notifier,
        public RecordingAccountNotifier $accountNotifier,
        public InMemoryFileStorage $storage,
        public FakeTranslator $translator,
        public RecordingMailer $mailer,
    ) {}

    public static function bind(Application $app): self
    {
        $fakes = new self(
            new FakeGateway,
            new FakeWebhookVerifier,
            new RecordingNotifier,
            new RecordingAccountNotifier,
            new InMemoryFileStorage,
            new FakeTranslator,
            new RecordingMailer,
        );
        $app->instance(PaymentGateway::class, $fakes->gateway);
        $app->instance(PaymentWebhookVerifier::class, $fakes->verifier);
        $app->instance(BookingNotifier::class, $fakes->notifier);
        $app->instance(AccountNotifier::class, $fakes->accountNotifier);
        $app->instance(AuthLinkNotifier::class, $fakes->accountNotifier);
        $app->instance(FileStorage::class, $fakes->storage);
        $app->instance(TranslationService::class, $fakes->translator);
        $app->instance(Mailer::class, $fakes->mailer);

        return $fakes;
    }
}
