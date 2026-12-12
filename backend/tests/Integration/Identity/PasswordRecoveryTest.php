<?php

declare(strict_types=1);

namespace Tests\Integration\Identity;

use App\Application\UseCases\Identity\EmailLinkIssuer;
use App\Application\UseCases\Identity\UpdatePassword;
use App\Application\UseCases\Identity\UpdatePasswordInput;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Locale;
use Illuminate\Support\Facades\DB;

/** Recuperación y cambio de contraseña (`describe('recuperación de contraseña')` de local-identity.test.ts). */
final class PasswordRecoveryTest extends IdentityTestCase
{
    public function test_envia_un_enlace_al_correo_registrado_que_abre_sesion_y_permite_elegir_otra_contrasena(): void
    {
        $userId = $this->registerValeria()->user->id;

        $this->requestReset('VALERIA@example.test');
        $this->assertCount(1, $this->notifier->sent);
        $sent = $this->notifier->sent[0];
        $this->assertSame('reset_password', $sent['kind']);
        $this->assertSame('valeria@example.test', $sent['to']->email);
        $this->assertSame(Locale::Es, $sent['to']->locale);
        $this->assertStringStartsWith('https://app.test/auth/callback?code=', $sent['url']);
        $this->assertSame('/es/reset-password', RecordingAuthLinkNotifier::queryParam($sent['url'], 'next'));

        $session = $this->redeem($this->notifier->lastCode())->unwrap();
        $this->assertSame('valeria@example.test', $session->user->email);
        $this->assertSame($userId, $this->tokenOwner($session->token));

        $updated = $this->app->make(UpdatePassword::class)
            ->execute(new UpdatePasswordInput($this->diner($userId), 'una-clave-nueva-123', $session->token));
        $this->assertTrue($updated->isOk());

        $this->assertTrue($this->signIn('valeria@example.test', 'una-clave-segura')->isErr());
        $this->assertTrue($this->signIn('valeria@example.test', 'una-clave-nueva-123')->isOk());
    }

    public function test_el_enlace_va_en_el_idioma_en_que_se_pidio(): void
    {
        $this->registerValeria();

        $this->requestReset('valeria@example.test', Locale::En);

        $this->assertSame(Locale::En, $this->notifier->sent[0]['to']->locale);
        $this->assertSame('/en/reset-password', RecordingAuthLinkNotifier::queryParam($this->notifier->lastUrl(), 'next'));
    }

    public function test_no_revela_si_un_correo_tiene_cuenta_no_envia_nada_y_no_falla(): void
    {
        $this->requestReset('nadie@example.test', Locale::En);

        $this->assertSame([], $this->notifier->sent);
        $this->assertSame(0, DB::table('email_links')->count());
    }

    public function test_el_enlace_vence_y_no_se_puede_manipular(): void
    {
        $this->registerValeria();
        $this->requestReset('valeria@example.test');
        $code = $this->notifier->lastCode();

        // En la base solo queda el SHA-256 del código (32 bytes aleatorios en base64url).
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $code);
        $row = DB::table('email_links')->first();
        $this->assertNotNull($row);
        $this->assertSame(hash('sha256', $code), $row->token_hash);
        $this->assertSame(EmailLinkIssuer::hashCode($code), $row->token_hash);
        $this->assertSame('2027-01-10 19:00:00.000', $row->expires_at);
        $this->assertSame(0, DB::table('email_links')->where('token_hash', $code)->count());

        $tampered = substr($code, 0, -1).(str_ends_with($code, 'A') ? 'B' : 'A');
        foreach ([$tampered, 'basura', '', '   ', hash('sha256', $code)] as $invalid) {
            $result = $this->redeem($invalid);
            $this->assertSame(ErrorCode::InvalidCredentials, $result->error()->errorCode, "código: {$invalid}");
        }

        $this->clock->advanceHours(61 / 60);
        $expired = $this->redeem($code);
        $this->assertSame(ErrorCode::InvalidCredentials, $expired->error()->errorCode); // venció
        $this->assertSame(1, DB::table('personal_access_tokens')->count()); // solo la sesión del registro
    }

    public function test_el_enlace_sirve_una_sola_vez(): void
    {
        $this->registerValeria();
        $this->requestReset('valeria@example.test');
        $code = $this->notifier->lastCode();

        $this->assertTrue($this->redeem($code)->isOk());
        $again = $this->redeem($code);
        $this->assertSame(ErrorCode::InvalidCredentials, $again->error()->errorCode);
        $this->assertSame('El enlace no es válido o ya venció', $again->error()->getMessage());
    }

    public function test_pedir_otro_enlace_invalida_el_anterior(): void
    {
        $this->registerValeria();
        $this->requestReset('valeria@example.test');
        $first = $this->notifier->lastCode();
        $this->requestReset('valeria@example.test');
        $second = $this->notifier->lastCode();

        $this->assertNotSame($first, $second);
        $this->assertTrue($this->redeem($first)->isErr());
        $this->assertTrue($this->redeem($second)->isOk());
    }

    public function test_abrir_el_enlace_de_recuperacion_tambien_verifica_el_correo(): void
    {
        $this->requireEmailVerification();
        $this->signUp()->unwrap();
        $this->assertSame(ErrorCode::EmailNotVerified, $this->signIn('valeria@example.test', 'una-clave-segura')->error()->errorCode);

        $this->requestReset('valeria@example.test');
        $this->assertTrue($this->redeem($this->notifier->lastCode())->isOk());

        $this->assertNotNull(DB::table('users')->value('email_verified_at'));
        $this->assertTrue($this->signIn('valeria@example.test', 'una-clave-segura')->isOk());
    }

    public function test_cambiar_la_contrasena_exige_al_menos_8_caracteres_y_una_cuenta_existente(): void
    {
        $session = $this->registerValeria();
        $update = $this->app->make(UpdatePassword::class);

        $weak = $update->execute(new UpdatePasswordInput($this->diner($session->user->id), '1234', $session->token));
        $this->assertSame(ErrorCode::WeakPassword, $weak->error()->errorCode);
        $this->assertTrue($this->signIn('valeria@example.test', 'una-clave-segura')->isOk()); // no cambió

        $anonymous = $update->execute(new UpdatePasswordInput($this->diner('00000000-0000-4000-8000-999999999999'), 'una-clave-nueva-123'));
        $this->assertSame(ErrorCode::Forbidden, $anonymous->error()->errorCode);
    }

    public function test_cambiar_la_contrasena_cierra_las_demas_sesiones_e_invalida_los_enlaces_pendientes(): void
    {
        $current = $this->registerValeria();
        $userId = $current->user->id;
        $otherDevice = $this->signIn('valeria@example.test', 'una-clave-segura')->unwrap();
        $this->requestReset('valeria@example.test');
        $pendingCode = $this->notifier->lastCode();

        $this->app->make(UpdatePassword::class)
            ->execute(new UpdatePasswordInput($this->diner($userId), 'una-clave-nueva-123', $current->token))
            ->unwrap();

        $this->assertSame($userId, $this->tokenOwner($current->token));
        $this->assertNull($this->tokenOwner($otherDevice->token));
        $this->assertTrue($this->redeem($pendingCode)->isErr());
    }

    public function test_un_correo_caido_no_rompe_la_recuperacion(): void
    {
        $this->registerValeria();
        $this->notifier->failing = true;

        $this->requestReset('valeria@example.test');

        $this->assertTrue($this->logger->has('error', 'recuperación de contraseña'));
    }
}
