import type { Clock, Logger } from '@/application/ports/system';

export class SystemClock implements Clock {
  now(): Date {
    return new Date();
  }
}

/** Registro estructurado en una línea JSON (fácil de filtrar en los logs de Railway). */
export class ConsoleLogger implements Logger {
  constructor(private readonly silent = false) {}

  info(message: string, context?: Record<string, unknown>): void {
    this.write('info', message, context);
  }
  warn(message: string, context?: Record<string, unknown>): void {
    this.write('warn', message, context);
  }
  error(message: string, context?: Record<string, unknown>): void {
    this.write('error', message, context);
  }

  private write(
    level: 'info' | 'warn' | 'error',
    message: string,
    context?: Record<string, unknown>,
  ): void {
    if (this.silent) return;
    const line = JSON.stringify({ level, message, ...context, time: new Date().toISOString() });
    (level === 'error' ? console.error : level === 'warn' ? console.warn : console.log)(line);
  }
}
