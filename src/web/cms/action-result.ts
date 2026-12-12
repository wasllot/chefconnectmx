import type { DomainError, ErrorCode } from '@/domain/shared/errors';
import type { ContentIssue } from './content';

/**
 * Resultado serializable de una Server Action del CMS (lo recibe un componente de cliente). Los fallos llevan el código de
 * negocio (mensaje en `errors.*`) y, si la API lo dio, el motivo fino (`details.reason`, mensaje en `cms.reasons.*`).
 */
export type ActionResult<T> =
  | { readonly ok: true; readonly value: T }
  | {
      readonly ok: false;
      readonly code: ErrorCode;
      readonly reason: string | null;
      readonly details: Readonly<Record<string, unknown>>;
      /** Problemas del contenido (validación del BFF o de la API), hasta 20. */
      readonly issues?: readonly ContentIssue[];
    };

export const success = <T>(value: T): ActionResult<T> => ({ ok: true, value });

export function failure(
  code: ErrorCode,
  reason: string | null = null,
  details: Readonly<Record<string, unknown>> = {},
  issues?: readonly ContentIssue[],
): ActionResult<never> {
  return { ok: false, code, reason, details, ...(issues ? { issues } : {}) };
}

/** `DomainError` de la API → fallo serializable (los detalles vienen de JSON: se copian tal cual). */
export function fromDomainError(error: DomainError): ActionResult<never> {
  const details = JSON.parse(JSON.stringify(error.details ?? {})) as Record<string, unknown>;
  const reason = typeof details['reason'] === 'string' ? details['reason'] : null;
  const issues = Array.isArray(details['issues'])
    ? (details['issues'] as Array<Record<string, unknown>>).map((issue) => ({
        path: String(issue['path'] ?? ''),
        message: String(issue['message'] ?? issue['rule'] ?? ''),
      }))
    : undefined;
  return failure(error.code, reason, details, issues);
}
