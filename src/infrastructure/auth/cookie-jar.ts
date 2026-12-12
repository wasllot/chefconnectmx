export interface CookieOptions {
  readonly httpOnly?: boolean;
  readonly secure?: boolean;
  readonly sameSite?: 'lax' | 'strict' | 'none' | boolean;
  readonly path?: string;
  readonly maxAge?: number;
  readonly expires?: Date;
  readonly domain?: string;
}

/** Lo mínimo que los proveedores de identidad necesitan de las cookies (Next.js las implementa por petición). */
export interface CookieJar {
  getAll(): ReadonlyArray<{ readonly name: string; readonly value: string }>;
  get(name: string): string | undefined;
  set(name: string, value: string, options?: CookieOptions): void;
  delete(name: string): void;
}
