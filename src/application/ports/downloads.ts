/**
 * Descargas autenticadas que el servidor web reenvía tal cual desde la API de Laravel:
 * el navegador nunca habla con la API ni conoce el token. Devuelven la respuesta cruda; quien la reenvía decide
 * qué encabezados conservar.
 */
export interface DownloadProxy {
  /** Documento privado de un aliado (`GET /admin/documents/{id}`). */
  adminDocument(id: string): Promise<Response>;
  /** Exportación de liquidaciones en CSV (`GET /admin/payouts/export?kind=`). */
  payoutsExport(kind: 'due' | 'paid'): Promise<Response>;
}
