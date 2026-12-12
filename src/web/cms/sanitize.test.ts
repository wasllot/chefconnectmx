import { describe, expect, it } from 'vitest';
import { decodeEntities, htmlToText, sanitizeRichText } from './sanitize';

describe('saneado del texto enriquecido al pintar', () => {
  it('conserva la lista permitida y quita lo demás (scripts, estilos, eventos, iframes)', () => {
    const html =
      '<h2>Título</h2><p onclick="x()" style="color:red">Hola <strong>mundo</strong> <em>y</em> <u>más</u></p>' +
      '<script>alert(1)</script><iframe src="https://x"></iframe><img src="x" onerror="y"><ul><li>uno</li></ul>' +
      '<blockquote>cita</blockquote><table><tr><td>t</td></tr></table>';
    const safe = sanitizeRichText(html);
    expect(safe).toContain('<h2>Título</h2>');
    expect(safe).toContain('<p>Hola <strong>mundo</strong> <em>y</em> <u>más</u></p>');
    expect(safe).toContain('<ul><li>uno</li></ul>');
    expect(safe).toContain('<blockquote>cita</blockquote>');
    for (const bad of [
      'script',
      'iframe',
      'img',
      'onclick',
      'style',
      'onerror',
      'table',
      'alert',
    ]) {
      expect(safe).not.toContain(bad);
    }
  });

  it('el h1 baja a h2 (la página ya tiene su H1)', () => {
    expect(sanitizeRichText('<h1>Grande</h1>')).toBe('<h2>Grande</h2>');
  });

  it('enlaces: solo https/mailto/tel/relativos y target=_blank con rel seguro', () => {
    expect(sanitizeRichText('<a href="javascript:alert(1)">x</a>')).toBe('<a>x</a>');
    expect(sanitizeRichText('<a href="http://x.com">x</a>')).toBe('<a>x</a>');
    expect(sanitizeRichText('<a href="//evil.com">x</a>')).toBe('<a>x</a>');
    expect(sanitizeRichText('<a href="https://x.com" target="_blank">x</a>')).toBe(
      '<a href="https://x.com" target="_blank" rel="noopener noreferrer">x</a>',
    );
    expect(sanitizeRichText('<a href="mailto:a@b.mx">x</a>')).toBe('<a href="mailto:a@b.mx">x</a>');
  });

  it('con idioma, las rutas del sitio reciben el prefijo del idioma visitado', () => {
    expect(sanitizeRichText('<a href="/how-it-works">x</a>', 'en')).toBe(
      '<a href="/en/how-it-works">x</a>',
    );
    expect(sanitizeRichText('<a href="/es/faq">x</a>', 'en')).toBe('<a href="/es/faq">x</a>');
  });

  it('pasa HTML a texto (párrafos separados por línea en blanco) y decodifica entidades', () => {
    expect(htmlToText('<p>Uno &amp; dos</p><p>Tres<br>cuatro</p><ul><li>cinco</li></ul>')).toBe(
      'Uno & dos\n\nTres\n\ncuatro\n\ncinco',
    );
    expect(htmlToText('')).toBe('');
    expect(decodeEntities('&lt;b&gt; &#233; &#xE9; &quot;x&quot; &nbsp;')).toBe('<b> é é "x"  ');
  });
});
