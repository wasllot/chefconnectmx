/**
 * Redirecciones del sitio: normalización y coincidencia con **las mismas reglas que la API** (`RedirectRules` y
 * `RedirectEngine` en Laravel, docs/API-CMS.md §1.1 y §1.3). Lo usa el `proxy.ts` con la instantánea de
 * `GET /cms/redirects/snapshot`.
 */

export const REDIRECT_STATUS_CODES = [301, 302, 307, 308, 410, 451] as const;
export type RedirectStatusCode = (typeof REDIRECT_STATUS_CODES)[number];

/** 410 (ya no existe) y 451 (no disponible por motivos legales) no redirigen: responden con su código. */
export const GONE_STATUS_CODES: readonly number[] = [410, 451];

export const REDIRECT_MATCH_TYPES = ['exact', 'prefix', 'regex'] as const;
export type RedirectMatchType = (typeof REDIRECT_MATCH_TYPES)[number];

/** Regla tal como llega en la instantánea (`{ m, s, t, c, q }`). */
export interface SnapshotRule {
  readonly m: RedirectMatchType;
  readonly s: string;
  readonly t: string;
  readonly c: number;
  readonly q: boolean;
}

export interface RedirectSnapshot {
  readonly version: string;
  readonly rules: readonly SnapshotRule[];
}

/**
 * Normaliza una ruta igual que la API: sin query ni fragmento, `\` → `/`, minúsculas, una sola barra y sin barra final
 * (salvo `/`).
 */
export function normalizePath(raw: string): string {
  const withoutQuery = raw.trim().split(/[?#]/, 1)[0] ?? '';
  const lowered = withoutQuery.replace(/\\/g, '/').toLowerCase();
  const path = `/${lowered.replace(/^\/+/, '')}`.replace(/\/+/g, '/');
  return path === '/' ? '/' : path.replace(/\/+$/, '');
}

/** Patrón JS de una expresión de la API (PCRE con `~…~u`): con `u` si se puede y, si no, sin ella. */
export function compilePattern(pattern: string): RegExp | null {
  try {
    return new RegExp(pattern, 'u');
  } catch {
    try {
      return new RegExp(pattern);
    } catch {
      return null;
    }
  }
}

/** Destino de una regla para una ruta ya normalizada, o `null` si no aplica. Con 410/451 devuelve `''`. */
export function applyRule(
  rule: SnapshotRule,
  path: string,
  compiled?: RegExp | null,
): string | null {
  const gone = GONE_STATUS_CODES.includes(rule.c);
  if (rule.m === 'exact') return path === rule.s ? (gone ? '' : rule.t) : null;

  if (rule.m === 'prefix') {
    if (path !== rule.s && !path.startsWith(`${rule.s}/`)) return null;
    if (gone) return '';
    const rest = path.slice(rule.s.length);
    const [base = '', query] = splitOnce(rule.t, '?');
    return `${base.replace(/\/+$/, '')}${rest}${query !== undefined ? `?${query}` : ''}`;
  }

  const regex = compiled === undefined ? compilePattern(rule.s) : compiled;
  if (!regex) return null;
  const groups = regex.exec(path);
  if (!groups) return null;
  if (gone) return '';
  return rule.t.replace(/\$(\d)/g, (_, n: string) => groups[Number(n)] ?? '');
}

function splitOnce(text: string, separator: string): [string, string | undefined] {
  const at = text.indexOf(separator);
  return at < 0 ? [text, undefined] : [text.slice(0, at), text.slice(at + 1)];
}

/** Coincidencia de una petición con una regla. */
export interface RedirectMatch {
  /** Destino ya resuelto (ruta o URL); `''` con 410/451. */
  readonly target: string;
  readonly status: number;
  readonly preserveQuery: boolean;
}

/**
 * Reglas preparadas para buscar rápido: mapa de exactas, prefijos (del más largo al más corto) y expresiones ya
 * compiladas (las inválidas se descartan). El orden de evaluación es el de la API: exactas, prefijos, expresiones.
 */
export class RedirectMatcher {
  private readonly exact = new Map<string, SnapshotRule>();
  private readonly prefixes: SnapshotRule[] = [];
  private readonly regexes: { readonly rule: SnapshotRule; readonly regex: RegExp }[] = [];

  constructor(rules: readonly SnapshotRule[]) {
    for (const rule of rules) {
      if (rule.m === 'exact') {
        if (!this.exact.has(rule.s)) this.exact.set(rule.s, rule);
      } else if (rule.m === 'prefix') this.prefixes.push(rule);
      else {
        const regex = compilePattern(rule.s);
        if (regex) this.regexes.push({ rule, regex });
      }
    }
    this.prefixes.sort((a, b) => b.s.length - a.s.length);
  }

  get size(): number {
    return this.exact.size + this.prefixes.length + this.regexes.length;
  }

  /** Busca la regla que aplica a una ruta (se normaliza aquí). */
  match(rawPath: string): RedirectMatch | null {
    const path = normalizePath(rawPath);
    const exact = this.exact.get(path);
    if (exact) return toMatch(exact, applyRule(exact, path));
    for (const rule of this.prefixes) {
      const target = applyRule(rule, path);
      if (target !== null) return toMatch(rule, target);
    }
    for (const { rule, regex } of this.regexes) {
      const target = applyRule(rule, path, regex);
      if (target !== null) return toMatch(rule, target);
    }
    return null;
  }
}

function toMatch(rule: SnapshotRule, target: string | null): RedirectMatch | null {
  if (target === null) return null;
  const gone = GONE_STATUS_CODES.includes(rule.c);
  // Un prefijo que apunta a «/» sin resto queda vacío: es la portada.
  return { target: gone ? '' : target || '/', status: rule.c, preserveQuery: rule.q };
}

/**
 * Agrega la query de la petición al destino cuando la regla la conserva (si el destino ya trae una, se combinan con
 * `&`).
 */
export function withQuery(target: string, search: string, preserve: boolean): string {
  const query = search.replace(/^\?/, '');
  if (!preserve || !query) return target;
  const [base, hash] = splitOnce(target, '#');
  const joined = base.includes('?') ? `${base}&${query}` : `${base}?${query}`;
  return hash !== undefined ? `${joined}#${hash}` : joined;
}

/** ¿Es una instantánea con la forma esperada? (La del proxy viene de la red: se valida antes de usarla.) */
export function isRedirectSnapshot(value: unknown): value is RedirectSnapshot {
  if (typeof value !== 'object' || value === null) return false;
  const { version, rules } = value as { version?: unknown; rules?: unknown };
  return (
    typeof version === 'string' &&
    Array.isArray(rules) &&
    rules.every(
      (rule: unknown) =>
        typeof rule === 'object' &&
        rule !== null &&
        REDIRECT_MATCH_TYPES.includes((rule as SnapshotRule).m) &&
        typeof (rule as SnapshotRule).s === 'string' &&
        typeof (rule as SnapshotRule).t === 'string' &&
        typeof (rule as SnapshotRule).c === 'number' &&
        typeof (rule as SnapshotRule).q === 'boolean',
    )
  );
}
