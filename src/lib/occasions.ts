/** Ocasiones con página de aterrizaje propia. La clave es la misma en todos los idiomas; el texto va en los mensajes. */
export const OCCASIONS = [
  'christmas',
  'new-year',
  'birthday',
  'romantic-dinner',
  'bachelorette',
  'small-wedding',
] as const;
export type Occasion = (typeof OCCASIONS)[number];

export const isOccasion = (value: string): value is Occasion =>
  (OCCASIONS as readonly string[]).includes(value);
