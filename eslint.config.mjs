import { defineConfig, globalIgnores } from 'eslint/config';
import nextVitals from 'eslint-config-next/core-web-vitals';
import nextTypescript from 'eslint-config-next/typescript';

/** Paquetes y capas que cada capa de la arquitectura NO puede importar (regla de dependencia). */
const frameworkAndDrivers = ['next', 'next/*', 'next-intl', 'next-intl/*', 'react', 'react-dom'];

const forbid = (group, message) => ({ patterns: [{ group, message }] });

export default defineConfig([
  ...nextVitals,
  ...nextTypescript,
  globalIgnores([
    '.next/**',
    'out/**',
    'build/**',
    'coverage/**',
    '.data/**',
    'next-env.d.ts',
    // La API de Laravel (PHP) tiene sus propias herramientas (Pint, PHPStan, PHPUnit).
    'backend/**',
    // Copias locales antes de cambios grandes (no se versionan).
    '.archive/**',
    // Reportes y bitácoras de las E2E y de Lighthouse (docs/E2E.md).
    '.e2e/**',
  ]),

  // Dominio: lógica de negocio pura. No conoce casos de uso, infraestructura, frameworks ni librerías de E/S.
  {
    files: ['src/domain/**/*.ts'],
    rules: {
      'no-restricted-imports': [
        'error',
        forbid(
          [
            '@/application/*',
            '@/infrastructure/*',
            '@/app/*',
            '@/config/*',
            '**/application/*',
            '**/infrastructure/*',
            ...frameworkAndDrivers,
            'zod',
          ],
          'El dominio no puede depender de aplicación, infraestructura, frameworks ni librerías externas.',
        ),
      ],
    },
  },

  // Aplicación: contratos de los casos de uso, puertos (interfaces) y modelos de lectura. Depende solo del dominio.
  {
    files: ['src/application/**/*.ts'],
    rules: {
      'no-restricted-imports': [
        'error',
        forbid(
          [
            '@/infrastructure/*',
            '@/app/*',
            '@/config/*',
            '**/infrastructure/*',
            ...frameworkAndDrivers,
          ],
          'La aplicación depende de puertos (interfaces), nunca de implementaciones concretas ni del framework.',
        ),
      ],
    },
  },

  // Infraestructura: adaptadores. Puede usar librerías, pero no conoce la capa web.
  {
    files: ['src/infrastructure/**/*.ts'],
    rules: {
      'no-restricted-imports': [
        'error',
        forbid(['@/app/*'], 'La infraestructura no puede depender de la capa web.'),
      ],
    },
  },

  // Web (Next.js): solo habla con la aplicación a través del contenedor, nunca con los adaptadores HTTP.
  {
    files: ['src/app/**/*.{ts,tsx}', 'src/web/**/*.{ts,tsx}', 'src/components/**/*.{ts,tsx}'],
    rules: {
      'no-restricted-imports': [
        'error',
        forbid(
          ['@/infrastructure/api/*', '@/infrastructure/system/*'],
          'La capa web usa el contenedor (@/infrastructure/container); no importa adaptadores directamente.',
        ),
      ],
    },
  },

  {
    rules: {
      '@typescript-eslint/no-unused-vars': [
        'error',
        { argsIgnorePattern: '^_', varsIgnorePattern: '^_', ignoreRestSiblings: true },
      ],
      '@typescript-eslint/consistent-type-imports': ['error', { fixStyle: 'inline-type-imports' }],
      eqeqeq: ['error', 'always'],
      'no-console': ['warn', { allow: ['warn', 'error', 'log'] }],
    },
  },
]);
