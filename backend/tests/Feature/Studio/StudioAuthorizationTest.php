<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Quién puede usar el panel: todas las rutas piden sesión (`401 unauthenticated`); las de escritura son solo del aliado
 * (`403 forbidden` para un comensal, aunque mande un cuerpo válido o mal formado), y la identidad sale del token, nunca del cuerpo.
 */
final class StudioAuthorizationTest extends StudioApiTestCase
{
    private const SOME_ID = '00000000-0000-4000-8000-0000000000aa';

    /** @return array<string, array{string, string}> */
    public static function allRoutes(): array
    {
        return [
            'get /ally/studio' => ['GET', 'studio'],
            ...self::allyRoutes(),
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function allyRoutes(): array
    {
        return [
            'patch /ally/profile' => ['PATCH', 'profile'],
            'put /ally/payout-account' => ['PUT', 'payout-account'],
            'post /ally/dishes' => ['POST', 'dishes'],
            'delete /ally/dishes/{id}' => ['DELETE', 'dishes/'.self::SOME_ID],
            'put /ally/packages' => ['PUT', 'packages'],
            'delete /ally/packages/{id}' => ['DELETE', 'packages/'.self::SOME_ID],
            'put /ally/availability' => ['PUT', 'availability'],
            'post /ally/gallery' => ['POST', 'gallery'],
            'delete /ally/gallery' => ['DELETE', 'gallery'],
            'put /ally/avatar' => ['PUT', 'avatar'],
            'post /ally/publish' => ['POST', 'publish'],
            'post /ally/unpublish' => ['POST', 'unpublish'],
        ];
    }

    #[DataProvider('allRoutes')]
    public function test_sin_sesion_responde_401(string $method, string $path): void
    {
        $this->assertApiError($this->json($method, self::API.'/'.$path), 401, 'unauthenticated');
    }

    public function test_un_token_invalido_responde_401(): void
    {
        $this->assertApiError(
            $this->getJson(self::API.'/studio', ['Authorization' => 'Bearer 1|no-es-un-token']),
            401,
            'unauthenticated',
        );
    }

    #[DataProvider('allyRoutes')]
    public function test_un_comensal_recibe_403_en_las_rutas_del_aliado(string $method, string $path): void
    {
        $this->asDiner();

        $this->assertApiError($this->json($method, self::API.'/'.$path, $this->validBodyFor($path)), 403, 'forbidden');
        // Con un cuerpo vacío también: no se le describe el formulario a quien no puede usarlo.
        $this->asDiner();
        $this->assertApiError($this->json($method, self::API.'/'.$path), 403, 'forbidden');
    }

    public function test_un_comensal_tampoco_puede_subir_fotos_por_multipart(): void
    {
        $this->asDiner();

        $this->assertApiError(
            $this->post(self::API.'/gallery', ['file' => UploadedFile::fake()->image('foto.png')], ['Accept' => 'application/json']),
            403,
            'forbidden',
        );
        $this->asDiner();
        $this->assertApiError(
            $this->post(self::API.'/avatar', ['_method' => 'PUT', 'file' => UploadedFile::fake()->image('foto.png')], ['Accept' => 'application/json']),
            403,
            'forbidden',
        );
        $this->assertSame([], $this->fakes->storage->files);
    }

    public function test_un_aliado_aun_no_aprobado_recibe_403(): void
    {
        DB::table('ally_profiles')->where('id', $this->world->otherAllyId)->update(['status' => 'pending', 'published_at' => null]);
        $this->asDiego();

        $this->assertApiError($this->patchJson(self::API.'/profile', $this->profileBody()), 403, 'forbidden');
        $this->assertApiError($this->postJson(self::API.'/publish'), 403, 'forbidden');
        // Pero sí ve su panel (el front muestra el estado de su solicitud).
        $this->getJson(self::API.'/studio')->assertOk()->assertJsonPath('data.studio.status', 'pending');
    }

    public function test_cada_aliado_edita_solo_su_propio_perfil_aunque_el_cuerpo_diga_otra_cosa(): void
    {
        $this->asDiego();

        // `actor`/`userId`/`allyId` en el cuerpo se ignoran: la identidad sale del token.
        $this->patchJson(self::API.'/profile', $this->profileBody([
            'actor' => ['userId' => $this->world->allyUserId, 'role' => 'ally'],
            'userId' => $this->world->allyUserId,
            'allyId' => $this->world->allyId,
            'headline' => ['es' => 'Frase de Diego', 'en' => 'Diego tagline'],
        ]))->assertOk();

        $this->assertSame('Frase de Diego', $this->studio()->headline->es);
        $this->assertSame('Cocina de autor', $this->studio($this->world->allyUserId)->headline->es);
    }

    /** @return array<string, mixed> */
    private function validBodyFor(string $path): array
    {
        return match ($path) {
            'profile' => $this->profileBody(),
            'payout-account' => ['clabe' => self::CLABE],
            'dishes' => self::dishBody(),
            'packages' => self::packageBody($this->world->mainDishIds + [2 => $this->world->dessertDishIds[0]]),
            'availability' => ['windows' => [], 'blockedDates' => []],
            'gallery' => ['path' => 'algo.png'],
            default => [],
        };
    }
}
