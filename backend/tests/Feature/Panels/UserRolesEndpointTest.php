<?php

declare(strict_types=1);

namespace Tests\Feature\Panels;

use Illuminate\Support\Facades\DB;

/** `PUT /panel/admin/users/{id}/role`: cambio de rol con bitácora, nunca el propio. */
final class UserRolesEndpointTest extends PanelsApiTestCase
{
    public function test_el_administrador_cambia_el_rol_y_queda_en_la_bitacora(): void
    {
        $this->actingAsWorld('admin')->putJson(self::API."/panel/admin/users/{$this->world->dinerId}/role", ['role' => 'admin'])
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $this->world->dinerId, 'role' => 'admin', 'previousRole' => 'diner']]);

        $this->assertSame('admin', DB::table('users')->where('id', $this->world->dinerId)->value('role'));
        $entry = DB::table('audit_log')->where('action', 'user.role_change')->first();
        $this->assertNotNull($entry);
        $this->assertSame($this->world->adminId, $entry->actor_id);
        $this->assertSame('user', $entry->entity);
        $this->assertSame($this->world->dinerId, $entry->entity_id);
        $this->assertSame(['from' => 'diner', 'to' => 'admin'], json_decode((string) $entry->detail, true));

        // El nuevo rol rige desde la siguiente petición: ya puede leer el panel de administración.
        $this->actingAsWorld('diner')->getJson(self::API.'/panel/admin/queue')->assertOk();
        // Y aparece en la tabla de usuarios y en la bitácora.
        $this->actingAsWorld('admin')->getJson(self::API.'/panel/admin/users?role=admin')->assertOk()->assertJsonPath('data.total', 2);
        $this->getJson(self::API.'/panel/admin/audit?action=user.role_change')->assertOk()
            ->assertJsonPath('data.items.0.detail', ['from' => 'diner', 'to' => 'admin'])
            ->assertJsonPath('data.items.0.actor.id', $this->world->adminId);
    }

    public function test_si_el_rol_no_cambia_no_escribe_nada(): void
    {
        $this->actingAsWorld('admin')->putJson(self::API."/panel/admin/users/{$this->world->allyUserId}/role", ['role' => 'ally'])
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $this->world->allyUserId, 'role' => 'ally', 'previousRole' => 'ally']]);
        $this->assertSame(0, DB::table('audit_log')->where('action', 'user.role_change')->count());
    }

    public function test_nadie_cambia_su_propio_rol_y_solo_el_administrador_cambia_roles(): void
    {
        $this->assertApiError(
            $this->actingAsWorld('admin')->putJson(self::API."/panel/admin/users/{$this->world->adminId}/role", ['role' => 'diner']),
            403,
            'forbidden',
        );
        $this->assertSame('admin', DB::table('users')->where('id', $this->world->adminId)->value('role'));

        foreach (['diner', 'ally'] as $who) {
            $this->assertApiError(
                $this->actingAsWorld($who)->putJson(self::API."/panel/admin/users/{$this->world->otherDinerId}/role", ['role' => 'admin']),
                403,
                'forbidden',
            );
        }
        $this->assertApiError($this->asGuest()->putJson(self::API."/panel/admin/users/{$this->world->otherDinerId}/role", ['role' => 'admin']), 401, 'unauthenticated');
        $this->assertSame('diner', DB::table('users')->where('id', $this->world->otherDinerId)->value('role'));
        $this->assertSame(0, DB::table('audit_log')->count());
    }

    /**
     * `editor` necesita la migración que amplía el CHECK de `users.role` (la escribe el frente del CMS). Mientras no exista, la prueba
     * se omite (la API respondería 500 al chocar con la restricción).
     */
    public function test_el_administrador_puede_asignar_el_rol_de_editor(): void
    {
        $clause = '';
        try {
            $clause = (string) (DB::selectOne("SELECT CHECK_CLAUSE AS clause FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'users_role_check'")->clause ?? '');
        } catch (\Throwable) {
            // Sin `information_schema.CHECK_CONSTRAINTS` no se puede saber: se intenta igual.
            $clause = 'editor';
        }
        if ($clause !== '' && ! str_contains($clause, 'editor')) {
            $this->markTestSkipped('La columna users.role todavía no admite editor (falta la migración del CMS).');
        }

        $this->actingAsWorld('admin')->putJson(self::API."/panel/admin/users/{$this->world->otherDinerId}/role", ['role' => 'editor'])
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $this->world->otherDinerId, 'role' => 'editor', 'previousRole' => 'diner']]);
        $this->getJson(self::API.'/panel/admin/users?role=editor')->assertOk()->assertJsonPath('data.items.0.id', $this->world->otherDinerId);
        $this->assertApiError($this->actingAsWorld('otherDiner')->getJson(self::API.'/panel/admin/queue'), 403, 'forbidden');
    }

    public function test_cuenta_inexistente_o_rol_invalido(): void
    {
        $this->actingAsWorld('admin');
        $this->assertApiError($this->putJson(self::API.'/panel/admin/users/00000000-0000-4000-9000-999999999999/role', ['role' => 'ally']), 404, 'not_found');
        $this->assertApiError($this->putJson(self::API.'/panel/admin/users/no-es-un-uuid/role', ['role' => 'ally']), 404, 'not_found');
        $this->assertApiError($this->putJson(self::API."/panel/admin/users/{$this->world->dinerId}/role", ['role' => 'owner']), 422, 'validation_failed');
        $this->assertApiError($this->putJson(self::API."/panel/admin/users/{$this->world->dinerId}/role", []), 422, 'validation_failed');
        $this->assertSame('diner', DB::table('users')->where('id', $this->world->dinerId)->value('role'));
    }
}
