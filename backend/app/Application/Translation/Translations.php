<?php

declare(strict_types=1);

namespace App\Application\Translation;

use App\Application\Ports\TranslationService;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Text;
use Psr\Log\LoggerInterface;
use Throwable;

/** Traducción asistida de los textos del aliado (equivale a `completeTranslations` de `application/translation.ts`). */
final class Translations
{
    /**
     * Completa el idioma que falta de cada texto con traducción asistida (RF-20). El aliado escribe en un idioma; si
     * deja vacío el otro, se propone una traducción que él puede corregir después. Si `$retranslate` es verdadero se
     * vuelve a generar el otro idioma aunque ya tenga texto. Si la traducción falla, el texto queda sin traducir y la
     * interfaz muestra el idioma disponible: nunca se pierde lo que el aliado escribió.
     *
     * Solo se pide traducir lo necesario, en una sola llamada; si no hay nada que traducir no se llama al servicio.
     * Las claves que el servicio no devuelva (o devuelva vacías) conservan su texto original.
     */
    public static function complete(
        TranslationService $translator,
        LoggerInterface $logger,
        TextFields $fields,
        Locale $source,
        bool $retranslate = false,
    ): TextFields {
        $target = $source->other();

        $pending = [];
        foreach ($fields->all() as $key => $text) {
            $from = Text::trim($text->get($source));
            $to = Text::trim($text->get($target));
            if ($from !== '' && ($to === '' || $retranslate)) {
                $pending[(string) $key] = $from;
            }
        }
        if ($pending === []) {
            return $fields;
        }

        try {
            $translated = $translator->translate($pending, $source, $target);
        } catch (Throwable $error) {
            $logger->warning('No se pudo traducir el contenido; se conserva sin traducir', [
                'error' => $error->getMessage(),
            ]);

            return $fields;
        }

        $result = [];
        foreach ($fields->all() as $key => $text) {
            $value = $translated[(string) $key] ?? null;
            $trimmed = is_string($value) ? Text::trim($value) : '';
            $result[$key] = $trimmed === '' ? $text : self::with($text, $target, $trimmed);
        }

        return new TextFields($result);
    }

    private static function with(LocalizedText $text, Locale $locale, string $value): LocalizedText
    {
        return $locale === Locale::Es
            ? new LocalizedText($value, $text->en)
            : new LocalizedText($text->es, $value);
    }
}
