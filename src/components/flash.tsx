import { getTranslations } from 'next-intl/server';
import { ERROR_CODES, type ErrorCode } from '@/domain/shared/errors';
import { Alert } from './alert';

/**
 * Mensajes de resultado tras una acción. `messages` es la lista de claves de éxito que la pantalla acepta; un
 * `ok` desconocido no muestra nada y un `error` solo se traduce si es un código de negocio conocido.
 */
export async function Flash({
  ok,
  error,
  messages,
}: {
  ok?: string | undefined;
  error?: string | undefined;
  messages: Readonly<Record<string, string>>;
}) {
  const errors = await getTranslations('errors');
  const code = ERROR_CODES.find((c): c is ErrorCode => c === error);
  const success = ok ? messages[ok] : undefined;
  if (!code && !success) return null;
  return (
    <div className="flash-in mb-6 space-y-3">
      {success && <Alert tone="success">{success}</Alert>}
      {code && <Alert tone="error">{errors(code)}</Alert>}
    </div>
  );
}
