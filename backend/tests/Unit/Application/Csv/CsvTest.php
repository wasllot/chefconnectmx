<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Csv;

use App\Application\Csv\Csv;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CsvTest extends TestCase
{
    // ---- cell ----

    #[Test]
    public function escapa_comas_comillas_y_saltos_de_linea(): void
    {
        $this->assertSame('"Ana, la ""chef"""', Csv::cell('Ana, la "chef"'));
        $this->assertSame("\"línea1\nlínea2\"", Csv::cell("línea1\nlínea2"));
        $this->assertSame('normal', Csv::cell('normal'));
    }

    #[Test]
    public function neutraliza_formulas_que_escribio_un_usuario_inyeccion_de_formulas_en_excel(): void
    {
        foreach (['=HYPERLINK("http://x")', '+1+1', '-2+3', '@SUM(A1)', "\tdato", "\rdato"] as $text) {
            $cell = Csv::cell($text);

            $this->assertTrue(str_starts_with((string) preg_replace('/^"/', '', $cell), "'"), $text);
        }
        $this->assertSame("'=1+1", Csv::cell('=1+1'));
    }

    #[Test]
    public function los_numeros_negativos_reales_no_se_alteran(): void
    {
        $this->assertSame('-5', Csv::cell(-5));
        $this->assertSame('1', Csv::cell(1));
    }

    // ---- toCsv ----

    #[Test]
    public function to_csv_termina_cada_fila_con_crlf(): void
    {
        $this->assertSame("a,b\r\n", Csv::toCsv([['a', 'b']]));
        $this->assertSame("a,\"b,c\"\r\n1,2\r\n", Csv::toCsv([['a', 'b,c'], [1, 2]]));
    }
}
