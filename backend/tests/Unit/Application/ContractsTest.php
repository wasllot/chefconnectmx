<?php

declare(strict_types=1);

namespace Tests\Unit\Application;

use App\Application\Ports\Repositories;
use App\Application\Ports\StoredPayment;
use App\Application\Ports\StudioView;
use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\AllyProfileView;
use App\Application\ReadModels\BookingView;
use App\Application\Uploads\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Los contratos de la capa de aplicación deben existir completos para que `Repositories` (y todo lo que dependa de los
 * puertos) se pueda resolver, y cada archivo debe declarar exactamente el tipo que su nombre indica (PSR-4).
 */
final class ContractsTest extends TestCase
{
    #[Test]
    public function repositories_resuelve_todos_los_tipos_de_su_constructor(): void
    {
        $constructor = (new ReflectionClass(Repositories::class))->getConstructor();
        $this->assertNotNull($constructor);

        // 10 de la fundación + contracargos y antifraude de CLABE (F5, dinero y riesgo).
        $this->assertCount(12, $constructor->getParameters());
        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();
            $this->assertInstanceOf(ReflectionNamedType::class, $type);
            $this->assertTrue(
                interface_exists($type->getName()),
                "Falta la interfaz {$type->getName()} (parámetro \${$parameter->getName()} de Repositories)",
            );
        }
    }

    #[Test]
    public function cada_archivo_de_application_declara_el_tipo_de_su_nombre(): void
    {
        $root = dirname(__DIR__, 3).'/app/Application';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        $count = 0;
        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = str_replace('/', '\\', substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $root)) + 1, -4));
            $class = 'App\\Application\\'.$relative;

            $this->assertTrue(
                class_exists($class) || interface_exists($class) || enum_exists($class),
                "El archivo {$relative}.php no declara {$class}",
            );
            $count++;
        }

        $this->assertGreaterThanOrEqual(90, $count);
    }

    #[Test]
    public function los_modelos_de_lectura_y_los_dto_son_inmutables(): void
    {
        foreach ([
            BookingView::class,
            AllyListItem::class,
            AllyProfileView::class,
            StoredPayment::class,
            StudioView::class,
            UploadedFile::class,
        ] as $dto) {
            $this->assertTrue((new ReflectionClass($dto))->isReadOnly(), "{$dto} debe ser readonly");
        }
    }
}
