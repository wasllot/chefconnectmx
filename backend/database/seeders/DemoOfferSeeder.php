<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\Ports\Clock;
use App\Domain\Ally\AllyDocumentType;
use App\Infrastructure\Persistence\Support\Sql;
use Database\Seeders\Demo\DemoCatalog;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use RuntimeException;

/**
 * Oferta y confianza de los aliados de demostración (F5: P-01 y P-02). SOLO para desarrollo local: se niega a correr fuera de
 * `APP_ENV=local` (o `testing`). `DemoDataSeeder` lo llama al terminar; en una base que ya tiene los aliados:
 *
 *     php artisan db:seed --class=DemoOfferSeeder
 *
 *  - **Evidencia de verificación**, para que el perfil muestre «qué verificamos»: CURP y RFC ficticios con formato válido
 *    (cifrados con APP_KEY, como los guarda el alta) y los cinco documentos del alta en el disco privado `ally-documents`
 *    (un PDF de muestra; la foto profesional es el retrato de `demo-media`).
 *  - **Nota de «qué incluye»** de algunos paquetes. Las inclusiones estructuradas ya las pone `DemoDataSeeder` (o la migración
 *    en una base anterior) con el reparto estándar del tipo de aliado.
 *  - **Detalle del equipo** acorde con ese reparto: cambia SOLO el texto genérico que tenían los paquetes de demostración
 *    anteriores («…cristalería y montaje», que contradecía «vajilla y cristalería: no incluye» del chef).
 *
 * Idempotente y solo llena lo vacío: no reemplaza un documento, una CURP, un RFC ni una nota que ya existan, y solo actúa sobre
 * los perfiles de demostración (slug y correo de `DemoCatalog`).
 */
final class DemoOfferSeeder extends Seeder
{
    /** CURP y RFC ficticios (formato válido, personas inventadas). */
    public const TAX_IDS = [
        'mariana-ortega' => ['curp' => 'OEMM900312MNTRRR05', 'rfc' => 'OEMM900312AB1'],
        'alejandro-ruiz' => ['curp' => 'RULA880704HJCZZL02', 'rfc' => 'RULA880704K21'],
        'diego-salazar' => ['curp' => 'SAGD910215HJCLMG08', 'rfc' => 'SAGD910215Q47'],
        'lucia-andrade' => ['curp' => 'AARL870923MDFNMC03', 'rfc' => 'AARL870923T65'],
    ];

    /**
     * Nota de «qué incluye» por aliado y nombre del paquete en español: [es, en].
     *
     * @var array<string, array<string, array{string, string}>>
     */
    public const INCLUSION_NOTES = [
        'mariana-ortega' => [
            'Cena Degustación de la Bahía' => [
                'Compro el pescado esa misma mañana; si el mar no da, lo cambio por el mejor producto del día y te aviso.',
                'I buy the fish that same morning; if the sea doesn’t cooperate, I swap it for the day’s best catch and let you know.',
            ],
            'Taquiza Gourmet' => [
                'Para más de 10 invitados llevo platos compostables; la cristalería es la de la casa.',
                'For more than 10 guests I bring compostable plates; glassware is the host’s.',
            ],
        ],
        'alejandro-ruiz' => [
            'Pasta Fresca en Vivo' => [
                'Llevo el horno de leña portátil: necesito un espacio exterior de 2 × 2 m.',
                'I bring the portable wood-fired oven: I need a 2 × 2 m outdoor space.',
            ],
        ],
        'diego-salazar' => [
            'Barra de Autor (3 cocteles)' => [
                'Incluye destilados, hielo y garnituras para tres cocteles por invitado, más la barra móvil.',
                'Includes spirits, ice and garnishes for three cocktails per guest, plus the mobile bar.',
            ],
        ],
        'lucia-andrade' => [
            'Cata de Vinos Mexicanos' => [
                'Copas de cata para cada invitado; los quesos del maridaje van incluidos.',
                'Tasting glasses for every guest; the paired cheeses are included.',
            ],
        ],
    ];

    /** PDF mínimo de muestra para los documentos del alta. */
    private const SAMPLE_PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
        ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

    private ConnectionInterface $db;

    private Filesystem $documents;

    private string $now;

    public function run(ConnectionInterface $db, Clock $clock, Encrypter $encrypter): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Los datos de demostración solo se cargan con APP_ENV=local (o testing); nunca en producción.');
        }

        $this->db = $db;
        $this->documents = Storage::disk((string) config('chefconnect.storage.private_disk', 'ally-documents'));
        $this->now = Sql::dateTime($clock->now());

        /** @var array<string, string> $emails slug → correo */
        $emails = array_column(DemoCatalog::ALLIES, 'email', 'slug');
        $filled = 0;
        foreach (DemoCatalog::allySlugs() as $slug) {
            $ally = $db->table('ally_profiles as a')
                ->join('users as u', 'u.id', '=', 'a.user_id')
                ->where('a.slug', $slug)
                ->where('u.email', $emails[$slug] ?? '')
                ->first(['a.id', 'a.user_id', 'a.type']);
            if ($ally === null) {
                continue; // No hay perfil de demostración con ese slug (o el slug es de otra persona).
            }
            $allyId = (string) $ally->id;
            $filled += $this->fillTaxIds($slug, $allyId, $encrypter);
            $filled += $this->fillDocuments($slug, $allyId, (string) $ally->user_id);
            $filled += $this->fillInclusionNotes($slug, $allyId);
            $filled += $this->replaceLegacyEquipment($allyId, (string) $ally->type);
        }

        $this->command?->info("Oferta y verificación de demostración: {$filled} campos llenados.");
    }

    /** Ruta de un documento de demostración en el disco privado, con la forma que usa el alta (`{userId}/{tipo}-{uuid}.ext`). */
    public static function documentPathFor(string $userId, string $slug, AllyDocumentType $type): string
    {
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, "chefconnectmx:demo-document:{$slug}:{$type->value}")->toString();
        $extension = $type === AllyDocumentType::ProfessionalPhoto ? 'jpg' : 'pdf';

        return "{$userId}/{$type->value}-{$uuid}.{$extension}";
    }

    private function fillTaxIds(string $slug, string $allyId, Encrypter $encrypter): int
    {
        $ids = self::TAX_IDS[$slug] ?? null;
        $row = $this->db->table('ally_private_details')->where('ally_id', $allyId)->first(['curp', 'rfc']);
        if ($ids === null || $row === null) {
            return 0;
        }
        $changes = [];
        if ($row->curp === null || $row->curp === '') {
            $changes['curp'] = $encrypter->encryptString($ids['curp']);
        }
        if ($row->rfc === null || $row->rfc === '') {
            $changes['rfc'] = $encrypter->encryptString($ids['rfc']);
        }
        if ($changes !== []) {
            $this->db->table('ally_private_details')->where('ally_id', $allyId)->update($changes + ['updated_at' => $this->now]);
        }

        return count($changes);
    }

    private function fillDocuments(string $slug, string $allyId, string $userId): int
    {
        $existing = $this->db->table('ally_documents')->where('ally_id', $allyId)->pluck('type')->all();
        $filled = 0;
        foreach (AllyDocumentType::cases() as $type) {
            if (in_array($type->value, $existing, true)) {
                continue;
            }
            $path = self::documentPathFor($userId, $slug, $type);
            if (! $this->documents->exists($path)) {
                $this->documents->put($path, $this->sampleFor($slug, $type));
            }
            $this->db->table('ally_documents')->insert([
                'id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "chefconnectmx:demo-document-row:{$slug}:{$type->value}")->toString(),
                'ally_id' => $allyId,
                'type' => $type->value,
                'storage_path' => $path,
                'file_name' => $type === AllyDocumentType::ProfessionalPhoto ? 'foto-profesional.jpg' : "{$type->value}-demo.pdf",
                'review_status' => 'pending',
                'created_at' => $this->now,
            ]);
            $filled++;
        }

        return $filled;
    }

    /** La foto profesional es el retrato de stock; el resto, un PDF de muestra. */
    private function sampleFor(string $slug, AllyDocumentType $type): string
    {
        if ($type !== AllyDocumentType::ProfessionalPhoto) {
            return self::SAMPLE_PDF;
        }
        $portrait = database_path("seeders/demo-media/{$slug}/retrato.jpg");
        if (! is_file($portrait)) {
            throw new RuntimeException("Falta la foto de demostración {$portrait}");
        }

        return (string) file_get_contents($portrait);
    }

    private function replaceLegacyEquipment(string $allyId, string $type): int
    {
        $equipment = DemoCatalog::EQUIPMENT[$type] ?? null;
        if ($equipment === null) {
            return 0;
        }

        return $this->db->table('packages')
            ->where('ally_id', $allyId)
            ->where('included_equipment_es', DemoCatalog::LEGACY_EQUIPMENT_ES)
            ->update([
                'included_equipment_es' => $equipment[0],
                'included_equipment_en' => $equipment[1],
                'updated_at' => $this->now,
            ]);
    }

    private function fillInclusionNotes(string $slug, string $allyId): int
    {
        $notes = self::INCLUSION_NOTES[$slug] ?? [];
        if ($notes === []) {
            return 0;
        }
        $rows = $this->db->table('packages')
            ->where('ally_id', $allyId)
            ->whereIn('name_es', array_keys($notes))
            ->whereNull('inclusions_note_es')
            ->whereNull('inclusions_note_en')
            ->get(['id', 'name_es']);
        foreach ($rows as $row) {
            [$es, $en] = $notes[(string) $row->name_es];
            $this->db->table('packages')->where('id', $row->id)->update([
                'inclusions_note_es' => $es,
                'inclusions_note_en' => $en,
                'updated_at' => $this->now,
            ]);
        }

        return $rows->count();
    }
}
