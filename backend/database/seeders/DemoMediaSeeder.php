<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\Ports\Clock;
use App\Infrastructure\Persistence\Support\Sql;
use Database\Seeders\Demo\DemoCatalog;
use Database\Seeders\Demo\DemoMedia;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Ramsey\Uuid\Uuid;
use RuntimeException;

/**
 * Fotos de stock (Unsplash; autor y licencia de cada una en `public/photos/CREDITS.md`) para los aliados de demostración:
 * retrato, galería, foto de cada paquete y de algunos platillos. SOLO para desarrollo local: se niega a correr fuera de
 * `APP_ENV=local` (o `testing`), igual que `DemoDataSeeder`, que lo llama al terminar de cargar una base nueva.
 *
 *     php artisan db:seed --class=DemoMediaSeeder
 *
 * Copia los archivos de `database/seeders/demo-media/<slug>/` al disco público `ally-media` con la estructura de rutas del
 * estudio del aliado (`{userId}/avatar-{uuid}.jpg`, `{userId}/gallery-{uuid}.jpg`; paquetes y platillos,
 * `{userId}/package-{uuid}.jpg` y `{userId}/dish-{uuid}.jpg`). El uuid es v5 (sale del slug y del archivo), así que volver a
 * correrlo no duplica archivos.
 *
 * Es idempotente y solo llena lo vacío: el retrato si no hay, la foto de un paquete o platillo que no tenga, y la galería si
 * está vacía o solo tiene las imágenes de relleno de `DemoMedia` (degradados). Nunca toca lo que el aliado subió y solo
 * actúa sobre los perfiles de demostración (slug y correo de `DemoCatalog`). Agregar fotos no cambia la lista de
 * publicación (la galería pasa de 3 rellenos a 5 fotos).
 */
final class DemoMediaSeeder extends Seeder
{
    /** Carpeta de los archivos fuente, relativa a `database/`. */
    private const SOURCE = 'seeders/demo-media';

    /**
     * Por aliado (slug): retrato, galería en orden, y foto de paquetes y platillos por su nombre en español.
     *
     * @var array<string, array{avatar: string, gallery: list<string>, packages: array<string, string>, dishes: array<string, string>}>
     */
    public const MEDIA = [
        'mariana-ortega' => [
            'avatar' => 'retrato.jpg',
            'gallery' => [
                'galeria-1-aguachile.jpg',
                'galeria-2-tostada-atun.jpg',
                'galeria-3-ceviche-atun.jpg',
                'galeria-4-tacos.jpg',
                'galeria-5-pescado-frito.jpg',
            ],
            'packages' => [
                'Cena Degustación de la Bahía' => 'galeria-1-aguachile.jpg',
                'Paquete VIP' => 'galeria-2-tostada-atun.jpg',
                'Taquiza Gourmet' => 'galeria-4-tacos.jpg',
            ],
            'dishes' => [
                'Ceviche de pescado del día' => 'galeria-1-aguachile.jpg',
                'Tostada de atún con aguacate' => 'galeria-2-tostada-atun.jpg',
                'Tacos de pescado estilo Baja' => 'galeria-4-tacos.jpg',
            ],
        ],
        'alejandro-ruiz' => [
            'avatar' => 'retrato.jpg',
            'gallery' => [
                'galeria-1-pasta-fresca.jpg',
                'galeria-2-ravioli.jpg',
                'galeria-3-burrata.jpg',
                'galeria-4-pulpo-brasas.jpg',
                'galeria-5-pulpo.jpg',
            ],
            'packages' => [
                'Cena Italiana Clásica' => 'galeria-1-pasta-fresca.jpg',
                'Mediterráneo para Compartir' => 'galeria-5-pulpo.jpg',
                'Pasta Fresca en Vivo' => 'galeria-2-ravioli.jpg',
            ],
            'dishes' => [
                'Burrata con tomates' => 'galeria-3-burrata.jpg',
                'Ravioli de ricotta y limón' => 'galeria-2-ravioli.jpg',
                'Pulpo a la parrilla' => 'galeria-5-pulpo.jpg',
                'Pasta fresca a mano' => 'galeria-1-pasta-fresca.jpg',
            ],
        ],
        'diego-salazar' => [
            'avatar' => 'retrato.jpg',
            'gallery' => [
                'galeria-1-coctel-servido.jpg',
                'galeria-2-coctel-tamarindo.jpg',
                'galeria-3-mezcal.jpg',
                'galeria-4-agave.jpg',
                'galeria-5-colado.jpg',
            ],
            'packages' => [
                'Barra de Autor (3 cocteles)' => 'galeria-1-coctel-servido.jpg',
                'Barra Premium (5 cocteles)' => 'galeria-2-coctel-tamarindo.jpg',
                'Taller de Mixología' => 'galeria-5-colado.jpg',
            ],
            'dishes' => [
                'Margarita de tamarindo' => 'galeria-2-coctel-tamarindo.jpg',
            ],
        ],
        'lucia-andrade' => [
            'avatar' => 'retrato.jpg',
            'gallery' => [
                'galeria-1-cata.jpg',
                'galeria-2-copas.jpg',
                'galeria-3-vino-tinto.jpg',
                'galeria-4-burbujas-mar.jpg',
                'galeria-5-atardecer.jpg',
            ],
            'packages' => [
                'Cata de Vinos Mexicanos' => 'galeria-1-cata.jpg',
                'Maridaje de Cinco Tiempos' => 'galeria-2-copas.jpg',
                'Cata de Burbujas al Atardecer' => 'galeria-4-burbujas-mar.jpg',
            ],
            'dishes' => [],
        ],
    ];

    private Filesystem $disk;

    private ConnectionInterface $db;

    private string $now;

    public function run(ConnectionInterface $db, Clock $clock): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Las fotos de demostración solo se cargan con APP_ENV=local (o testing); nunca en producción.');
        }

        $this->disk = Storage::disk((string) config('chefconnect.storage.public_disk', 'ally-media'));
        $this->db = $db;
        $this->now = Sql::dateTime($clock->now());

        /** @var array<string, string> $emails slug → correo */
        $emails = array_column(DemoCatalog::ALLIES, 'email', 'slug');
        $filled = 0;
        foreach (self::MEDIA as $slug => $media) {
            $ally = $db->table('ally_profiles as a')
                ->join('users as u', 'u.id', '=', 'a.user_id')
                ->where('a.slug', $slug)
                ->where('u.email', $emails[$slug] ?? '')
                ->first(['a.id', 'a.user_id', 'a.avatar_path', 'a.gallery_paths']);
            if ($ally === null) {
                continue; // No hay perfil de demostración con ese slug (o el slug es de otra persona).
            }
            $filled += $this->fillProfile($slug, $media, (string) $ally->id, (string) $ally->user_id, $ally->avatar_path, $ally->gallery_paths);
            $filled += $this->fillPhotos('packages', $slug, $media['packages'], (string) $ally->id, (string) $ally->user_id);
            $filled += $this->fillPhotos('dishes', $slug, $media['dishes'], (string) $ally->id, (string) $ally->user_id);
        }

        $this->command?->info("Fotos de demostración: {$filled} campos llenados.");
    }

    /**
     * Ruta de una foto de demostración dentro del disco `ally-media`, con la forma que usa el estudio del aliado.
     *
     * @param  'avatar'|'gallery'|'package'|'dish'  $kind
     */
    public static function pathFor(string $userId, string $slug, string $kind, string $file): string
    {
        $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, "chefconnectmx:demo-media:{$slug}:{$kind}:{$file}")->toString();

        return "{$userId}/{$kind}-{$uuid}.".pathinfo($file, PATHINFO_EXTENSION);
    }

    /**
     * Rutas de la galería de stock de un aliado de demostración, en orden.
     *
     * @return list<string>
     */
    public static function galleryPathsFor(string $userId, string $slug): array
    {
        return array_map(
            static fn (string $file): string => self::pathFor($userId, $slug, 'gallery', $file),
            self::MEDIA[$slug]['gallery'] ?? [],
        );
    }

    /**
     * Retrato y galería del perfil (solo lo vacío o de relleno).
     *
     * @param  array{avatar: string, gallery: list<string>, packages: array<string, string>, dishes: array<string, string>}  $media
     */
    private function fillProfile(string $slug, array $media, string $allyId, string $userId, mixed $avatarPath, mixed $galleryPaths): int
    {
        $changes = [];
        if ($avatarPath === null || $avatarPath === '') {
            $changes['avatar_path'] = $this->store($slug, $media['avatar'], self::pathFor($userId, $slug, 'avatar', $media['avatar']));
        }

        $gallery = Sql::stringList($galleryPaths);
        if (array_diff($gallery, DemoMedia::galleryPaths($slug)) === []) {
            $changes['gallery_paths'] = Sql::json(array_map(
                fn (string $file): string => $this->store($slug, $file, self::pathFor($userId, $slug, 'gallery', $file)),
                $media['gallery'],
            ));
        }

        if ($changes !== []) {
            $this->db->table('ally_profiles')->where('id', $allyId)->update($changes + ['updated_at' => $this->now]);
        }

        return count($changes);
    }

    /**
     * Foto de los paquetes o platillos del aliado que no tienen, por su nombre en español.
     *
     * @param  'packages'|'dishes'  $table
     * @param  array<string, string>  $files  nombre en español → archivo
     */
    private function fillPhotos(string $table, string $slug, array $files, string $allyId, string $userId): int
    {
        if ($files === []) {
            return 0;
        }
        $kind = $table === 'packages' ? 'package' : 'dish';
        $rows = $this->db->table($table)
            ->where('ally_id', $allyId)
            ->whereIn('name_es', array_keys($files))
            ->where(static fn ($query) => $query->whereNull('photo_path')->orWhere('photo_path', ''))
            ->get(['id', 'name_es']);

        foreach ($rows as $row) {
            $file = $files[(string) $row->name_es];
            $path = $this->store($slug, $file, self::pathFor($userId, $slug, $kind, $file));
            $this->db->table($table)->where('id', $row->id)->update(['photo_path' => $path, 'updated_at' => $this->now]);
        }

        return $rows->count();
    }

    /** Copia el archivo fuente al disco (si aún no está) y devuelve su ruta. */
    private function store(string $slug, string $file, string $path): string
    {
        if (! $this->disk->exists($path)) {
            $source = database_path(self::SOURCE."/{$slug}/{$file}");
            if (! is_file($source)) {
                throw new RuntimeException("Falta la foto de demostración {$source}");
            }
            $this->disk->put($path, (string) file_get_contents($source));
        }

        return $path;
    }
}
