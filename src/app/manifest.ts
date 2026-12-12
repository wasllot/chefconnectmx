import type { MetadataRoute } from 'next';

/** Manifiesto de la aplicación web: nombre, colores de la marca e iconos al instalarla o fijarla en el móvil. */
export default function manifest(): MetadataRoute.Manifest {
  return {
    name: 'ChefConnectMX',
    short_name: 'ChefConnectMX',
    description:
      'Chefs, mixólogos y sommeliers privados en Bahía de Banderas y Puerto Vallarta. Reserva y paga por adelantado.',
    start_url: '/es',
    display: 'standalone',
    background_color: '#000000',
    theme_color: '#000000',
    icons: [
      { src: '/icon.png', sizes: '192x192', type: 'image/png' },
      { src: '/apple-icon.png', sizes: '180x180', type: 'image/png' },
    ],
  };
}
