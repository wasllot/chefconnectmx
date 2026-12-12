/** Reloj inyectable: la web y los adaptadores nunca llaman a `new Date()` directamente (las pruebas fijan la hora). */
export interface Clock {
  now(): Date;
}

export interface Logger {
  info(message: string, context?: Record<string, unknown>): void;
  warn(message: string, context?: Record<string, unknown>): void;
  error(message: string, context?: Record<string, unknown>): void;
}
