<?php

declare(strict_types=1);

namespace App\Domain\Ally;

/**
 * Identificadores legibles para la URL de un aliado (equivale a `ally/slug.ts`).
 */
final class Slug
{
    /** Longitud máxima del slug. */
    private const MAX_LENGTH = 60;

    /**
     * Letras con acento (y variantes) → letra ASCII en minúscula. Es la tabla de descomposición canónica
     * Unicode (NFD) de las letras latinas, que el TS obtenía con `normalize('NFD')` + quitar marcas combinantes.
     * Se lleva en el código porque la extensión `intl` (`Normalizer`) no es obligatoria en el servidor.
     * Incluye el signo Kelvin (U+212A) y el signo Ångström (U+212B), que se descomponen en K y Å.
     *
     * @var array<string, string>
     */
    private const FOLDED_LETTERS = [
        'a' => "ÀÁÂÃÄÅàáâãäåĀāĂăĄąǍǎǞǟǠǡǺǻȀȁȂȃȦȧḀḁẠạẢảẤấẦầẨẩẪẫẬậẮắẰằẲẳẴẵẶặ\u{212B}",
        'b' => 'ḂḃḄḅḆḇ',
        'c' => 'ÇçĆćĈĉĊċČčḈḉ',
        'd' => 'ĎďḊḋḌḍḎḏḐḑḒḓ',
        'e' => 'ÈÉÊËèéêëĒēĔĕĖėĘęĚěȄȅȆȇȨȩḔḕḖḗḘḙḚḛḜḝẸẹẺẻẼẽẾếỀềỂểỄễỆệ',
        'f' => 'Ḟḟ',
        'g' => 'ĜĝĞğĠġĢģǦǧǴǵḠḡ',
        'h' => 'ĤĥȞȟḢḣḤḥḦḧḨḩḪḫẖ',
        'i' => 'ÌÍÎÏìíîïĨĩĪīĬĭĮįİǏǐȈȉȊȋḬḭḮḯỈỉỊị',
        'j' => 'Ĵĵǰ',
        'k' => "ĶķǨǩḰḱḲḳḴḵ\u{212A}",
        'l' => 'ĹĺĻļĽľḶḷḸḹḺḻḼḽ',
        'm' => 'ḾḿṀṁṂṃ',
        'n' => 'ÑñŃńŅņŇňǸǹṄṅṆṇṈṉṊṋ',
        'o' => 'ÒÓÔÕÖòóôõöŌōŎŏŐőƠơǑǒǪǫǬǭȌȍȎȏȪȫȬȭȮȯȰȱṌṍṎṏṐṑṒṓỌọỎỏỐốỒồỔổỖỗỘộỚớỜờỞởỠỡỢợ',
        'p' => 'ṔṕṖṗ',
        'r' => 'ŔŕŖŗŘřȐȑȒȓṘṙṚṛṜṝṞṟ',
        's' => 'ŚśŜŝŞşŠšȘșṠṡṢṣṤṥṦṧṨṩ',
        't' => 'ŢţŤťȚțṪṫṬṭṮṯṰṱẗ',
        'u' => 'ÙÚÛÜùúûüŨũŪūŬŭŮůŰűŲųƯưǓǔǕǖǗǘǙǚǛǜȔȕȖȗṲṳṴṵṶṷṸṹṺṻỤụỦủỨứỪừỬửỮữỰự',
        'v' => 'ṼṽṾṿ',
        'w' => 'ŴŵẀẁẂẃẄẅẆẇẈẉẘ',
        'x' => 'ẊẋẌẍ',
        'y' => 'ÝýÿŶŷŸȲȳẎẏẙỲỳỴỵỶỷỸỹ',
        'z' => 'ŹźŻżŽžẐẑẒẓẔẕ',
    ];

    /**
     * Convierte un nombre en un identificador legible para la URL: "María José Ortega" → "maria-jose-ortega".
     * Quita acentos, pasa a minúsculas y deja solo letras, números y guiones (coincide con el CHECK de la base de
     * datos de la versión anterior). Máximo 60 caracteres; si no queda nada, "aliado".
     */
    public static function slugify(string $name): string
    {
        $folded = strtr($name, self::foldMap());
        // Quita marcas combinantes U+0300–U+036F de texto ya descompuesto (secuencias UTF-8 CC 80–CD AF).
        $folded = preg_replace('/\xCC[\x80-\xBF]|\xCD[\x80-\xAF]/', '', $folded) ?? $folded;

        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($folded)) ?? '';
        $slug = trim($slug, '-');
        $slug = rtrim(substr($slug, 0, self::MAX_LENGTH), '-');

        return $slug === '' ? 'aliado' : $slug;
    }

    /**
     * Primer slug libre: "ana-lopez", "ana-lopez-2", "ana-lopez-3"… (`uniqueSlug` del TS, síncrono).
     * Tras 998 intentos agrega la hora actual en milisegundos (último recurso, igual que el TS).
     *
     * @param  callable(string): bool  $isTaken  Devuelve true si el slug ya está en uso.
     */
    public static function unique(string $name, callable $isTaken): string
    {
        $base = self::slugify($name);
        if (! $isTaken($base)) {
            return $base;
        }
        for ($n = 2; $n < 1000; $n++) {
            $candidate = "{$base}-{$n}";
            if (! $isTaken($candidate)) {
                return $candidate;
            }
        }

        return $base.'-'.(int) round(microtime(true) * 1000);
    }

    /**
     * @return array<string, string>
     */
    private static function foldMap(): array
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (self::FOLDED_LETTERS as $letter => $variants) {
                foreach (mb_str_split($variants) as $variant) {
                    $map[$variant] = $letter;
                }
            }
        }

        return $map;
    }
}
