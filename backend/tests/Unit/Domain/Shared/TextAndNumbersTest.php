<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared;

use App\Domain\Shared\Numbers;
use App\Domain\Shared\Text;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TextAndNumbersTest extends TestCase
{
    #[Test]
    public function trim_recorta_espacios_unicode_como_javascript(): void
    {
        $this->assertSame('hola', Text::trim("  \t\n hola \r\n"));
        $this->assertSame('hola', Text::trim("\u{00A0}\u{FEFF}hola\u{3000}\u{2028}"));
        $this->assertSame('', Text::trim("\u{00A0} "));
        $this->assertSame('a  b', Text::trim(' a  b '));
        // El \x85 (NEL) y el \x00 no son espacios para JavaScript
        $this->assertSame("\u{0085}x", Text::trim("\u{0085}x"));
    }

    #[Test]
    public function words_separa_por_espacios_y_descarta_vacios(): void
    {
        $this->assertSame(['uno', 'dos', 'tres'], Text::words("  uno   dos\ntres "));
        $this->assertSame([], Text::words(''));
        $this->assertSame([], Text::words("   \n\t"));
        $this->assertSame(['a', 'b'], Text::words("a\u{00A0}b"));
    }

    #[Test]
    public function remove_whitespace_quita_todo_espacio(): void
    {
        $this->assertSame('0020100777', Text::removeWhitespace(" 0020 1007\t77\u{00A0}"));
    }

    #[Test]
    public function integer_or_null_sigue_number_is_integer(): void
    {
        $this->assertSame(3, Numbers::integerOrNull(3));
        $this->assertSame(3, Numbers::integerOrNull(3.0));
        $this->assertSame(-2, Numbers::integerOrNull(-2.0));
        $this->assertNull(Numbers::integerOrNull(3.5));
        $this->assertNull(Numbers::integerOrNull(NAN));
        $this->assertNull(Numbers::integerOrNull(INF));
        $this->assertNull(Numbers::integerOrNull(1e300));
    }
}
