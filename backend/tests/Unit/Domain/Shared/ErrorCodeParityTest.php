<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared;

use App\Domain\Shared\ErrorCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * El catálogo de códigos de error de PHP debe ser idéntico al del código TypeScript original
 * (`src/domain/shared/errors.ts`): el front y los clientes del API dependen de esos valores.
 */
final class ErrorCodeParityTest extends TestCase
{
    /**
     * @return list<string>|null null si no existe el TS (repositorio sin el front)
     */
    private function typeScriptCodes(): ?array
    {
        $path = dirname(__DIR__, 5).'/src/domain/shared/errors.ts';
        if (! is_file($path)) {
            return null;
        }

        $source = (string) file_get_contents($path);
        $this->assertSame(
            1,
            preg_match('/ERROR_CODES\s*=\s*\[(.*?)\]\s*as\s+const/s', $source, $block),
            'No se encontró el arreglo ERROR_CODES en errors.ts',
        );

        $withoutComments = (string) preg_replace('#//[^\n]*#', '', $block[1]);
        preg_match_all("/'([a-z0-9_]+)'/", $withoutComments, $matches);

        return $matches[1];
    }

    #[Test]
    public function el_conjunto_de_codigos_es_identico_al_de_typescript(): void
    {
        $codes = $this->typeScriptCodes();
        if ($codes === null) {
            $this->markTestSkipped('No existe src/domain/shared/errors.ts (el front en TypeScript no está en este repositorio).');
        }

        $this->assertNotEmpty($codes);
        $this->assertSame($codes, array_values(array_unique($codes)), 'El TS tiene códigos repetidos');

        $php = array_map(static fn (ErrorCode $case): string => $case->value, ErrorCode::cases());
        sort($codes);
        sort($php);

        $this->assertSame($codes, $php);
    }

    #[Test]
    public function cada_caso_es_el_pascal_case_de_su_valor(): void
    {
        foreach (ErrorCode::cases() as $case) {
            $expected = str_replace(' ', '', ucwords(str_replace('_', ' ', $case->value)));
            $this->assertSame($expected, $case->name);
        }
    }

    #[Test]
    public function los_valores_no_se_repiten_y_se_pueden_resolver_desde_texto(): void
    {
        $values = array_map(static fn (ErrorCode $case): string => $case->value, ErrorCode::cases());

        $this->assertSame($values, array_values(array_unique($values)));
        $this->assertSame(ErrorCode::LeadTimeTooShort, ErrorCode::from('lead_time_too_short'));
        $this->assertNull(ErrorCode::tryFrom('no_existe'));
    }
}
