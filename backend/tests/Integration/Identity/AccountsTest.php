<?php

declare(strict_types=1);

namespace Tests\Integration\Identity;

use App\Application\UseCases\Identity\GetCurrentUser;
use App\Application\UseCases\Identity\SignOut;
use App\Application\UseCases\Identity\SignOutInput;
use App\Application\UserRole;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Locale;
use Illuminate\Support\Facades\DB;
use Tests\Support\World;

/** Registro, inicio y cierre de sesión (`describe('identidad local')` de local-identity.test.ts). */
final class AccountsTest extends IdentityTestCase
{
    public function test_registra_a_un_comensal_con_sus_datos_y_terminos_aceptados_y_abre_sesion(): void
    {
        $registration = $this->signUp()->unwrap();
        $this->assertFalse($registration->needsEmailVerification);
        $this->assertNotNull($registration->session);

        $userId = $registration->session->user->id;
        $this->assertSame($userId, $this->tokenOwner($registration->session->token));

        $user = $this->app->make(GetCurrentUser::class)->execute($this->diner($userId));
        $this->assertNotNull($user);
        $this->assertSame(UserRole::Diner, $user->role);
        $this->assertSame('Valeria Moreno', $user->fullName);
        $this->assertSame('valeria@example.test', $user->email);
        $this->assertSame('+52 322 111 2222', $user->phone);
        $this->assertSame(Locale::Es, $user->locale);
        $this->assertEquals($user, $registration->session->user);

        $row = DB::table('users')->where('id', $userId)->first();
        $this->assertNotNull($row);
        $this->assertSame('terms-1', $row->terms_version);
        $this->assertSame('privacy-1', $row->privacy_version);
        $this->assertSame('2027-01-10 18:00:00.000', $row->terms_accepted_at);
        $this->assertSame('2027-01-10 18:00:00.000', $row->privacy_accepted_at);
        $this->assertNull($row->email_verified_at);
        $this->assertNotSame('una-clave-segura', $row->password);
        // Nada se envía por correo si no se exige verificación.
        $this->assertSame([], $this->notifier->sent);
    }

    public function test_guarda_el_correo_recortado_y_en_minusculas(): void
    {
        $session = $this->signUp(['email' => '  Valeria@Example.TEST ', 'fullName' => '  Valeria Moreno '])->unwrap()->session;
        $this->assertNotNull($session);

        $this->assertSame('valeria@example.test', $session->user->email);
        $this->assertSame('Valeria Moreno', $session->user->fullName);
        $this->assertSame('valeria@example.test', DB::table('users')->value('email'));
    }

    public function test_rechaza_contrasenas_debiles_y_correos_repetidos(): void
    {
        $weak = $this->signUp(['password' => '1234']);
        $this->assertTrue($weak->isErr());
        $this->assertSame(ErrorCode::WeakPassword, $weak->error()->errorCode);
        $this->assertSame(0, DB::table('users')->count());

        $this->signUp()->unwrap();
        $duplicate = $this->signUp(['email' => 'VALERIA@example.test']);
        $this->assertTrue($duplicate->isErr());
        $this->assertSame(ErrorCode::EmailAlreadyRegistered, $duplicate->error()->errorCode);
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_inicia_y_cierra_sesion(): void
    {
        $session = $this->registerValeria();
        $userId = $session->user->id;

        $this->app->make(SignOut::class)->execute(new SignOutInput($this->diner($userId), $session->token));
        $this->assertNull($this->tokenOwner($session->token));

        $bad = $this->signIn('valeria@example.test', 'incorrecta');
        $this->assertSame(ErrorCode::InvalidCredentials, $bad->error()->errorCode);
        $unknown = $this->signIn('nadie@example.test', 'una-clave-segura');
        $this->assertSame(ErrorCode::InvalidCredentials, $unknown->error()->errorCode);
        // El mismo mensaje en ambos casos: no se distingue un correo sin cuenta de una contraseña equivocada.
        $this->assertSame($bad->error()->getMessage(), $unknown->error()->getMessage());

        $good = $this->signIn('Valeria@Example.test', 'una-clave-segura')->unwrap();
        $this->assertSame('valeria@example.test', $good->user->email);
        $this->assertSame($userId, $this->tokenOwner($good->token));
    }

    public function test_cerrar_sesion_solo_revoca_el_token_propio(): void
    {
        $valeria = $this->registerValeria();
        $thomas = $this->signUp(['email' => 'thomas@example.test', 'fullName' => 'Thomas Reed'])->unwrap()->session;
        $this->assertNotNull($thomas);
        $otherDevice = $this->signIn('valeria@example.test', 'una-clave-segura')->unwrap();

        // Con el token de otra persona no se revoca nada.
        $this->app->make(SignOut::class)->execute(new SignOutInput($this->diner($valeria->user->id), $thomas->token));
        $this->assertSame($thomas->user->id, $this->tokenOwner($thomas->token));

        // Cerrar la sesión en un dispositivo no cierra las demás.
        $this->app->make(SignOut::class)->execute(new SignOutInput($this->diner($valeria->user->id), $valeria->token));
        $this->assertNull($this->tokenOwner($valeria->token));
        $this->assertSame($valeria->user->id, $this->tokenOwner($otherDevice->token));
    }

    public function test_una_cuenta_sin_contrasena_no_puede_iniciar_sesion(): void
    {
        $world = World::seed(); // sus cuentas guardan el marcador '!' en lugar de un hash

        $result = $this->signIn('valeria.moreno@example.test', '!');
        $this->assertSame(ErrorCode::InvalidCredentials, $result->error()->errorCode);
        $this->assertNotNull($this->app->make(GetCurrentUser::class)->execute($world->actors['diner']));
    }

    public function test_con_verificacion_obligatoria_el_registro_no_abre_sesion_y_manda_el_enlace(): void
    {
        $this->requireEmailVerification();

        $registration = $this->signUp(['locale' => 'en'])->unwrap();
        $this->assertTrue($registration->needsEmailVerification);
        $this->assertNull($registration->session);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());

        $this->assertCount(1, $this->notifier->sent);
        $sent = $this->notifier->sent[0];
        $this->assertSame('verify_email', $sent['kind']);
        $this->assertSame('valeria@example.test', $sent['to']->email);
        $this->assertSame('Valeria Moreno', $sent['to']->name);
        $this->assertSame(Locale::En, $sent['to']->locale);
        $this->assertStringStartsWith('https://app.test/auth/callback?code=', $sent['url']);
        $this->assertSame('/en', RecordingAuthLinkNotifier::queryParam($sent['url'], 'next'));
    }

    public function test_sin_verificar_el_correo_no_se_inicia_sesion_y_se_reenvia_el_enlace(): void
    {
        $this->requireEmailVerification();
        $this->signUp()->unwrap();
        $firstCode = $this->notifier->lastCode();

        $wrongPassword = $this->signIn('valeria@example.test', 'incorrecta');
        $this->assertSame(ErrorCode::InvalidCredentials, $wrongPassword->error()->errorCode);
        $this->assertCount(1, $this->notifier->sent); // sin la contraseña correcta no se envía nada

        $unverified = $this->signIn('valeria@example.test', 'una-clave-segura');
        $this->assertSame(ErrorCode::EmailNotVerified, $unverified->error()->errorCode);
        $this->assertCount(2, $this->notifier->sent);
        $this->assertSame('verify_email', $this->notifier->sent[1]['kind']);

        // El enlace nuevo deja sin efecto al anterior.
        $this->assertSame(ErrorCode::InvalidCredentials, $this->redeem($firstCode)->error()->errorCode);
        $session = $this->redeem($this->notifier->lastCode())->unwrap();
        $this->assertSame('valeria@example.test', $session->user->email);
        $this->assertSame('2027-01-10 18:00:00.000', DB::table('users')->value('email_verified_at'));

        $this->assertTrue($this->signIn('valeria@example.test', 'una-clave-segura')->isOk());
    }

    public function test_un_correo_caido_no_impide_registrarse(): void
    {
        $this->requireEmailVerification();
        $this->notifier->failing = true;

        $registration = $this->signUp()->unwrap();
        $this->assertTrue($registration->needsEmailVerification);
        $this->assertSame(1, DB::table('users')->count());
        $this->assertTrue($this->logger->has('error', 'verificación de correo'));
    }
}
