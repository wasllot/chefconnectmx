import type { StaticImageData } from 'next/image';
import type { AllyType } from '@/domain/ally/ally-type';
import type { Occasion } from '@/lib/occasions';
import chefAndMixologist from '../../../public/photos/chef-y-mixologo-chefconnect.jpg';
import plating from '../../../public/photos/chef-emplatado.jpg';
import pastry from '../../../public/photos/chefconnect-experiencia.jpg';
import handsPlating from '../../../public/photos/experiencias-culinarias-chefconnect-mexico.jpg';
import newYearChampagne from '../../../public/photos/ano-nuevo-champan.jpg';
import archSunset from '../../../public/photos/arco-mesa-atardecer.jpg';
import banderasBayPalms from '../../../public/photos/bahia-banderas-malecon-palmeras.jpg';
import beachWeddingTable from '../../../public/photos/boda-mesa-playa.jpg';
import romanticSeaside from '../../../public/photos/cena-romantica-mar-atardecer.jpg';
import seafoodPlating from '../../../public/photos/chef-emplatando-mariscos.jpg';
import kitchenFire from '../../../public/photos/cocina-fuego-penumbra.jpg';
import cocktailSpotlight from '../../../public/photos/coctel-luz-barra.jpg';
import birthdayCake from '../../../public/photos/cumpleanos-pastel-velas.jpg';
import toastCocktails from '../../../public/photos/despedida-brindis-cocteles.jpg';
import knifeHerbs from '../../../public/photos/manos-cuchillo-hierbas.jpg';
import herbsChopping from '../../../public/photos/manos-picando-hierbas.jpg';
import homeDinnerTable from '../../../public/photos/mesa-cena-velas-casa.jpg';
import candlelitGlasses from '../../../public/photos/mesa-copas-velas.jpg';
import longTable from '../../../public/photos/mesa-larga-velas-flores.jpg';
import setTable from '../../../public/photos/mesa-puesta-velas-flores.jpg';
import christmasTable from '../../../public/photos/navidad-mesa-velas.jpg';
import nuevoVallartaMarina from '../../../public/photos/nuevo-vallarta-marina-atardecer.jpg';
import craftChef from '../../../public/photos/oficio-chef-flambeado.jpg';
import craftMixologist from '../../../public/photos/oficio-mixologo-coctel.jpg';
import craftSommelier from '../../../public/photos/oficio-sommelier-copas.jpg';
import vallartaMalecon from '../../../public/photos/puerto-vallarta-malecon-arcos.jpg';
import puntaMitaBeach from '../../../public/photos/punta-mita-playa-atardecer.jpg';
import sayulitaPalms from '../../../public/photos/sayulita-palmeras-atardecer.jpg';
import sayulitaDusk from '../../../public/photos/sayulita-playa-crepusculo.jpg';
import terraceCandle from '../../../public/photos/terraza-mesa-vela.jpg';
import type { ImageRef } from './photo';

/**
 * Registro de fotografías del sitio, todas en `public/photos/` (importación estática: ancho, alto y desenfoque
 * automáticos; `next/image` sirve AVIF/WebP al tamaño de `sizes`).
 *
 * - Las cuatro primeras son las propias del sitio actual (chefconnectmx.com, lista de docs/research/02b §12.1). Sus
 *   metadatos EXIF las acreditan a un fotógrafo (maxgurov.com): confirmar la licencia de uso (docs/BRAND-AND-SEO.md).
 * - El resto son fotos de stock de Unsplash (licencia de Unsplash: uso comercial sin atribución obligatoria), elegidas
 *   por petición del cliente para cubrir los lugares sin foto o que repetían las mismas cuatro: cálidas, de poca luz y
 *   sin caras reconocibles (no deben parecer «nuestros aliados»). Autor y enlace de cada una en `public/photos/CREDITS.md`.
 *
 * `BrandFrame` (textura de marca) queda solo para la 404, la página de error y el aliado real que aún no sube foto.
 * El texto alternativo vive en `messages/*.json` (`photos.<clave>`), en los dos idiomas. Medidas: ancho×alto del archivo.
 */
export const PHOTOS = {
  /** 1800×960 · manos que emplatan con pinzas sobre tabla; fondo oscuro. Héroe. */
  handsPlating: { src: handsPlating, position: '44% 50%' },
  /** 1800×1134 · plato con higos y la mano del chef; fondo claro. */
  plating: { src: plating, position: '50% 50%' },
  /** 1800×1028 · repostera trabajando con manga; cocina oscura y cálida. */
  pastry: { src: pastry, position: '62% 40%' },
  /** 1000×797 · chef y mixólogo con el logotipo al centro (resolución justa: módulos ≤ 600 px). */
  chefAndMixologist: { src: chefAndMixologist, position: '50% 50%' },

  // Zonas (`ZONE_PHOTOS`). Paisajes reales de la Bahía de Banderas y la Riviera Nayarit al atardecer.
  /** 1600×1067 · Puerto Vallarta: palmeras y arcos del malecón a contraluz, cielo naranja. */
  vallartaMalecon: { src: vallartaMalecon, position: '48% 60%' },
  /** 1200×1800 · Sayulita: palmeras a contraluz con el sol bajo; vertical. */
  sayulitaPalms: { src: sayulitaPalms, position: '55% 55%' },
  /** 1600×1200 · marina de Nuevo Vallarta al atardecer, con la sierra al fondo. */
  nuevoVallartaMarina: { src: nuevoVallartaMarina, position: '45% 50%' },
  /** 1600×1067 · Punta Mita: sol dorado sobre la playa de piedra. */
  puntaMitaBeach: { src: puntaMitaBeach, position: '52% 50%' },
  /** 1600×1067 · playa de Sayulita al crepúsculo, cielo rosado y la punta al fondo (se usa para San Pancho, vecina). */
  sayulitaDusk: { src: sayulitaDusk, position: '40% 50%' },
  /** 1600×1074 · malecón de Nuevo Vallarta con palmeras frente a la bahía y la sierra; luz suave de tarde. */
  banderasBayPalms: { src: banderasBayPalms, position: '50% 50%' },

  // Ocasiones (`OCCASION_PHOTOS`).
  /** 1200×1799 · mesa navideña: vela roja, copas talladas y follaje; penumbra. */
  christmasTable: { src: christmasTable, position: '35% 45%' },
  /** 1600×1067 · champán vertido en copas, luz ámbar; fondo oscuro. */
  newYearChampagne: { src: newYearChampagne, position: '60% 50%' },
  /** 1200×1802 · pastel de chocolate con velas encendidas sobre fondo negro. */
  birthdayCake: { src: birthdayCake, position: '50% 70%' },
  /** 1600×900 · mesa para dos frente al mar al atardecer, farol y dos copas. */
  romanticSeaside: { src: romanticSeaside, position: '55% 60%' },
  /** 1600×1065 · manos que brindan con cocteles; sin caras. */
  toastCocktails: { src: toastCocktails, position: '55% 50%' },
  /** 1200×1800 · mesa de boda en la arena frente al mar, farol y sillas blancas; vertical. */
  beachWeddingTable: { src: beachWeddingTable, position: '60% 60%' },

  // Oficios (`ALLY_TYPE_PHOTOS`). Paneles verticales: manos y producto, nunca la cara.
  /** 1200×1800 · sartén flameada en la estufa, cocina oscura. */
  craftChef: { src: craftChef, position: '45% 45%' },
  /** 1200×1800 · manos que mezclan un coctel rojo con cuchara de bar; penumbra. */
  craftMixologist: { src: craftMixologist, position: '55% 60%' },
  /** 1200×1800 · mano que gira una copa en una cata de vino tinto; bodega en penumbra. */
  craftSommelier: { src: craftSommelier, position: '45% 55%' },

  // Pasos, héroes, llamados a la acción y bandas.
  /** 1200×1767 · manos de chef que emplatan mariscos; luz cálida. */
  seafoodPlating: { src: seafoodPlating, position: '50% 45%' },
  /** 2200×1467 · mesa larga con flores y velas en penumbra (banda a sangre). */
  longTable: { src: longTable, position: '50% 55%' },
  /** 1200×1800 · arco de piedra que enmarca el mar al atardecer, flores sobre la mesa (eco del arco de la marca). */
  archSunset: { src: archSunset, position: '50% 50%' },
  /** 1200×1800 · copas y cubiertos a la luz de las velas; muy oscura. */
  candlelitGlasses: { src: candlelitGlasses, position: '50% 50%' },
  /** 1600×1067 · manos que pican hierbas junto a cítricos e ingredientes. */
  herbsChopping: { src: herbsChopping, position: '62% 55%' },
  /** 1200×1800 · mesa de cena en casa con flores y velas, luz cálida. */
  homeDinnerTable: { src: homeDinnerTable, position: '50% 55%' },
  /** 1200×1800 · mesa puesta con velas altas, flores y cítricos. */
  setTable: { src: setTable, position: '55% 50%' },
  /** 1600×1067 · cuchillo que pica hierbas sobre tabla de madera; luz lateral. */
  knifeHerbs: { src: knifeHerbs, position: '50% 60%' },
  /** 1200×1500 · cocina en penumbra con fuego en la estufa; silueta del cocinero de espaldas. */
  kitchenFire: { src: kitchenFire, position: '45% 50%' },
  /** 1200×1797 · coctel con hierbas bajo un haz de luz sobre la barra de madera. */
  cocktailSpotlight: { src: cocktailSpotlight, position: '50% 55%' },
  /** 1200×1799 · mesa con vela en una terraza al anochecer, montañas al fondo. */
  terraceCandle: { src: terraceCandle, position: '50% 65%' },
} as const satisfies Record<string, { src: StaticImageData; position: string }>;

export type PhotoKey = keyof typeof PHOTOS;

/** Arma la referencia de imagen con su texto alternativo traducido. */
export const photo = (key: PhotoKey, alt: string): ImageRef => ({ ...PHOTOS[key], alt });

/**
 * Foto de cada zona por su slug (las zonas viven en la base: una zona nueva sin foto propia usa `zonePhotoKey`, que cae
 * en una vista genérica de la bahía). San Pancho no tiene foto libre propia: usa la playa vecina de Sayulita; Bucerías,
 * el malecón de Nuevo Vallarta sobre la misma bahía.
 */
export const ZONE_PHOTOS: Readonly<Record<string, PhotoKey>> = {
  'puerto-vallarta': 'vallartaMalecon',
  sayulita: 'sayulitaPalms',
  'nuevo-nayarit': 'nuevoVallartaMarina',
  'punta-de-mita': 'puntaMitaBeach',
  'san-pancho': 'sayulitaDusk',
  bucerias: 'banderasBayPalms',
};

/** Foto de una zona; las que no están en `ZONE_PHOTOS` usan la bahía. */
export const zonePhotoKey = (slug: string): PhotoKey => ZONE_PHOTOS[slug] ?? 'banderasBayPalms';

/** Foto de cada ocasión (una por ocasión: las listas ya no reciclan fotos con `% length`). */
export const OCCASION_PHOTOS: Readonly<Record<Occasion, PhotoKey>> = {
  christmas: 'christmasTable',
  'new-year': 'newYearChampagne',
  birthday: 'birthdayCake',
  'romantic-dinner': 'romanticSeaside',
  bachelorette: 'toastCocktails',
  'small-wedding': 'beachWeddingTable',
};

/** Foto de cada oficio (paneles de la portada y bloques del builder). */
export const ALLY_TYPE_PHOTOS: Readonly<Record<AllyType, PhotoKey>> = {
  chef: 'craftChef',
  mixologist: 'craftMixologist',
  sommelier: 'craftSommelier',
};
