import { notFound } from 'next/navigation';
import { ui } from '@/components/ui';
import { getContainer } from '@/infrastructure/container';

export const dynamic = 'force-dynamic';

/** Bandeja de los correos "enviados" en desarrollo (no sale nada por internet). */
export default async function DevOutboxPage() {
  const { dev } = await getContainer();
  const messages = (await dev?.listOutbox()) ?? null;
  if (!messages) notFound();

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-bold">Bandeja de correos simulados</h1>
      {messages.length === 0 && (
        <p className="text-sm text-muted">Aún no se ha enviado ningún correo.</p>
      )}
      {messages.map((message, index) => (
        <details key={index} className={ui.card}>
          <summary className="cursor-pointer text-sm font-semibold">
            {message.subject} <span className="font-normal text-muted">→ {message.to}</span>
          </summary>
          {/* El HTML es de nuestras plantillas, con el texto de usuarios ya escapado. Se aísla en un iframe. */}
          <iframe
            title={message.subject}
            srcDoc={message.html}
            sandbox=""
            className="mt-3 h-96 w-full rounded border border-line"
          />
        </details>
      ))}
    </div>
  );
}
