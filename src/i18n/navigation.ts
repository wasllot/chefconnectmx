import { createNavigation } from 'next-intl/navigation';
import { routing } from './routing';

const navigation = createNavigation(routing);

/** Enlaces y redirecciones que conservan el idioma de la URL. */
export const { Link, usePathname, useRouter, getPathname } = navigation;

// Anotación explícita: TypeScript solo estrecha tipos tras una llamada `never` si la función tiene tipo declarado.
// Así, después de `if (!user) redirect(...)`, `user` ya no es nulo.
export const redirect: typeof navigation.redirect = navigation.redirect;
