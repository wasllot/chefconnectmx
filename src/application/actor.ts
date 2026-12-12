import type { UserId } from '@/domain/shared/types';

export type UserRole = 'diner' | 'ally' | 'admin' | 'editor';

/** Quién ejecuta una acción. La API vuelve a autorizar con el token de la sesión; la web lo usa para su propia verificación. */
export interface Actor {
  readonly userId: UserId;
  readonly role: UserRole;
}
