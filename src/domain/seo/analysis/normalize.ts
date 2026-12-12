/**
 * Pliega un texto **solo para comparar** (nunca para mostrar): minúsculas y sin tildes ni diéresis, pero la ñ se
 * conserva como letra propia (igual que la API al buscar «frase clave ya usada»). También unifica los apóstrofos.
 */
export function fold(text: string): string {
  return text
    .toLowerCase()
    .replace(/ñ/g, '\u0001')
    .normalize('NFD')
    .replace(/\p{M}/gu, '')
    .replace(/\u0001/g, 'ñ')
    .replace(/[’‘`´]/g, "'");
}
