<?php

declare(strict_types=1);

namespace Tests\Integration\Cms;

use App\Application\Ports\Cms\MediaListFilter;
use App\Application\Ports\Cms\MediaQueries;
use App\Application\Ports\StorageBucket;
use App\Application\Ports\StoredFile;
use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Application\UseCases\Media\DeleteMedia;
use App\Application\UseCases\Media\DeleteMediaFolder;
use App\Application\UseCases\Media\SaveMediaFolder;
use App\Application\UseCases\Media\SaveMediaFolderInput;
use App\Application\UseCases\Media\UpdateMedia;
use App\Application\UseCases\Media\UpdateMediaInput;
use App\Application\UseCases\Media\UploadMedia;
use App\Application\UseCases\Media\UploadMediaInput;
use App\Domain\Cms\Media\MediaAsset;
use App\Domain\Cms\Media\MediaType;
use App\Domain\Cms\Media\MediaVariant;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Result;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/** Biblioteca de medios: subida por firma real con derivados WebP, deduplicación, metadatos, carpetas y bloqueo de borrado en uso. */
final class MediaLibraryTest extends CmsTestCase
{
    /** PNG real de un color (GD), del tamaño pedido. */
    public static function png(int $width, int $height, int $red = 178, int $green = 141, int $blue = 66): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $red, $green, $blue));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return Result<list<MediaAsset>>
     */
    private function upload(array $files, ?string $folderId = null): Result
    {
        return $this->service(UploadMedia::class)->execute(new UploadMediaInput($this->editor, $files, $folderId));
    }

    #[Test]
    public function sube_una_imagen_con_derivados_webp_dimensiones_y_color_dominante(): void
    {
        $asset = $this->upload([new UploadedFile('Mesa servida.png', 'image/png', self::png(3000, 1500))])->unwrap()[0];

        $this->assertSame(MediaType::Png, $asset->type);
        $this->assertSame('cms/2027/01/'.$asset->id.'.png', $asset->path);
        $this->assertSame('Mesa servida.png', $asset->originalName);
        $this->assertSame([3000, 1500], [$asset->width, $asset->height]);
        $this->assertSame('#b28d42', $asset->dominantColor);
        $this->assertSame([[640, 320], [1024, 512], [1600, 800], [2400, 1200]], array_map(static fn (MediaVariant $v): array => [$v->width, $v->height], $asset->variants));
        foreach ($asset->variants as $variant) {
            $this->assertSame('webp', $variant->format);
            $this->assertTrue($this->fakes->storage->has(StorageBucket::AllyMedia, $variant->path));
            $this->assertStringStartsWith('RIFF', (string) $this->fakes->storage->read(new StoredFile(StorageBucket::AllyMedia, $variant->path)));
        }
        $this->assertTrue($this->fakes->storage->has(StorageBucket::AllyMedia, $asset->path));
        $this->assertSame($asset->id, DB::table('media_assets')->value('id'));
    }

    #[Test]
    public function una_imagen_chica_no_se_amplia_y_un_pdf_no_tiene_derivados(): void
    {
        [$small, $pdf] = $this->upload([
            new UploadedFile('icono.png', 'image/png', self::png(300, 300)),
            new UploadedFile('menu.pdf', 'application/pdf', "%PDF-1.4\n%contenido"),
        ])->unwrap();

        $this->assertSame([300], array_map(static fn (MediaVariant $v): int => $v->width, $small->variants));
        $this->assertSame(MediaType::Pdf, $pdf->type);
        $this->assertSame([], $pdf->variants);
        $this->assertNull($pdf->width);
    }

    #[Test]
    public function el_mismo_archivo_no_se_guarda_dos_veces(): void
    {
        $bytes = self::png(800, 600);
        $first = $this->upload([new UploadedFile('a.png', 'image/png', $bytes)])->unwrap()[0];

        $second = $this->upload([new UploadedFile('b.png', 'image/png', $bytes)])->unwrap()[0];

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, DB::table('media_assets')->count());
    }

    #[Test]
    public function rechaza_svg_tipos_no_permitidos_imagenes_danadas_y_archivos_grandes(): void
    {
        $svg = $this->upload([new UploadedFile('logo.png', 'image/png', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>')]);
        $this->assertSame('upload_invalid', $svg->error()->errorCode->value);
        $this->assertStringContainsString('SVG', $svg->error()->getMessage());

        $this->assertSame('upload_invalid', $this->upload([new UploadedFile('a.gif', 'image/gif', 'GIF89a'.str_repeat("\0", 20))])->error()->errorCode->value);
        $this->assertSame('upload_invalid', $this->upload([new UploadedFile('a.png', 'image/png', "\x89PNG\r\n\x1A\n".'basura')])->error()->errorCode->value);
        $this->assertSame('upload_invalid', $this->upload([])->error()->errorCode->value);

        config(['chefconnect.cms.max_upload_mb' => 1]);
        $big = $this->upload([new UploadedFile('grande.png', 'image/png', "\x89PNG\r\n\x1A\n".str_repeat('x', 1024 * 1024 + 1))]);
        $this->assertSame('upload_invalid', $big->error()->errorCode->value);
        $this->assertSame(0, DB::table('media_assets')->count());
        $this->assertSame([], $this->fakes->storage->files, 'Si un archivo no sirve no se guarda ninguno');
    }

    #[Test]
    public function si_el_disco_falla_no_queda_nada_a_medias(): void
    {
        $this->fakes->storage->failUploads = true;

        $result = $this->upload([new UploadedFile('a.png', 'image/png', self::png(700, 400))]);

        $this->assertSame('upload_failed', $result->error()->errorCode->value);
        $this->assertSame(0, DB::table('media_assets')->count());
    }

    #[Test]
    public function edita_alt_por_idioma_carpeta_y_punto_focal(): void
    {
        $asset = $this->upload([new UploadedFile('a.png', 'image/png', self::png(700, 400))])->unwrap()[0];
        $folder = $this->service(SaveMediaFolder::class)->execute(new SaveMediaFolderInput($this->editor, null, 'Portada'))->unwrap();

        $updated = $this->service(UpdateMedia::class)->execute(new UpdateMediaInput(
            $this->editor, $asset->id, alt: new LocalizedText(' Mesa con vista al mar ', 'Table with an ocean view'),
            changeFolder: true, folderId: $folder->id, focalX: 30, focalY: 70,
        ))->unwrap();

        $this->assertSame('Mesa con vista al mar', $updated->alt->es);
        $this->assertSame('Table with an ocean view', $updated->alt->en);
        $this->assertSame($folder->id, $updated->folderId);
        $this->assertSame([30, 70], [$updated->focalX, $updated->focalY]);
        $this->assertSame('invalid_focal_point', $this->service(UpdateMedia::class)->execute(new UpdateMediaInput($this->editor, $asset->id, focalX: 101))->error()->details['reason']);
        $this->assertSame('too_long', $this->service(UpdateMedia::class)->execute(new UpdateMediaInput($this->editor, $asset->id, alt: new LocalizedText(str_repeat('a', 301), '')))->error()->details['reason']);

        $listed = $this->service(MediaQueries::class)->list(new MediaListFilter(q: 'vista al mar'));
        $this->assertSame(1, $listed->total);
    }

    #[Test]
    public function no_se_borra_un_medio_en_uso_por_un_borrador(): void
    {
        $asset = $this->upload([new UploadedFile('a.png', 'image/png', self::png(700, 400))])->unwrap()[0];
        $page = $this->createPage('/galeria', title: 'Galería');
        $this->saveDraft($page, self::content(extra: [['type' => 'ImageBand', 'props' => ['id' => 'IB-1', 'image' => ['mediaId' => $asset->id]]]]), 1)->unwrap();

        $blocked = $this->service(DeleteMedia::class)->execute(new CmsActionInput($this->editor, $asset->id));

        $this->assertSame('invalid_transition', $blocked->error()->errorCode->value);
        $this->assertSame('media_in_use', $blocked->error()->details['reason']);
        $this->assertSame([['entityType' => 'page', 'entityId' => $page, 'label' => 'Galería (/es/galeria)']], $blocked->error()->details['usages']);
        $this->assertSame(1, $this->service(MediaQueries::class)->item($asset->id)?->usageCount);

        // Al quitarlo del borrador ya se puede borrar (de forma lógica: los archivos se conservan).
        $this->saveDraft($page, self::content(), 2)->unwrap();
        $this->service(DeleteMedia::class)->execute(new CmsActionInput($this->editor, $asset->id))->unwrap();
        $this->assertNull($this->service(MediaQueries::class)->item($asset->id));
        $this->assertNotNull(DB::table('media_assets')->where('id', $asset->id)->value('deleted_at'));
        $this->assertTrue($this->fakes->storage->has(StorageBucket::AllyMedia, $asset->path));
    }

    #[Test]
    public function carpetas_anidadas_sin_ciclos_y_solo_se_borran_vacias(): void
    {
        $save = $this->service(SaveMediaFolder::class);
        $parent = $save->execute(new SaveMediaFolderInput($this->editor, null, 'Aliados'))->unwrap();
        $child = $save->execute(new SaveMediaFolderInput($this->editor, null, 'Chefs', true, $parent->id))->unwrap();

        $cycle = $save->execute(new SaveMediaFolderInput($this->editor, $parent->id, null, true, $child->id));
        $this->assertSame('folder_cycle', $cycle->error()->details['reason']);

        $notEmpty = $this->service(DeleteMediaFolder::class)->execute(new CmsActionInput($this->editor, $parent->id));
        $this->assertSame('folder_not_empty', $notEmpty->error()->details['reason']);

        $renamed = $save->execute(new SaveMediaFolderInput($this->editor, $child->id, 'Chefs privados', false))->unwrap();
        $this->assertSame([$parent->id, 'Chefs privados'], [$renamed->parentId, $renamed->name]);

        $this->service(DeleteMediaFolder::class)->execute(new CmsActionInput($this->editor, $child->id))->unwrap();
        $this->service(DeleteMediaFolder::class)->execute(new CmsActionInput($this->editor, $parent->id))->unwrap();
        $this->assertSame(0, DB::table('media_folders')->count());
    }
}
