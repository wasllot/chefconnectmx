'use client';

import { useTranslations } from 'next-intl';
import { useCallback } from 'react';
import type { ActionResult } from '@/web/cms/action-result';

/**
 * Texto de un fallo de una Server Action del CMS: el motivo fino de la API (`details.reason` → `cms.reasons.*`) si existe;
 * si no, el mensaje del código de negocio (`errors.*`). Nunca muestra texto que venga de la API.
 */
export function useActionMessage() {
  const reasons = useTranslations('cms.reasons');
  const errors = useTranslations('errors');
  return useCallback(
    (result: Extract<ActionResult<unknown>, { ok: false }>): string => {
      const values = {
        segment: String(result.details['segment'] ?? ''),
        name: String(result.details['name'] ?? ''),
      };
      if (result.code === 'concurrency_conflict') return reasons('concurrency');
      if (result.code === 'upload_invalid' && !result.reason) return reasons('upload', values);
      if (result.code === 'upload_failed') return reasons('upload_failed');
      if (result.reason && reasons.has(result.reason as 'generic')) {
        return reasons(result.reason as 'reserved_path', values);
      }
      if (result.code === 'invalid_transition') return reasons('generic');
      return errors(result.code);
    },
    [reasons, errors],
  );
}
