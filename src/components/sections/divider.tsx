import { Rule } from '@/components/site/reveal';
import { Section, type SectionStyle } from './section';

export interface DividerProps extends Pick<SectionStyle, 'background' | 'spacing' | 'animation'> {
  /** Etiqueta opcional a la izquierda del filete (p. ej. "02 · Paquetes"). */
  readonly label?: string;
}

/** Separador: filete de 1 px que se dibuja al entrar en vista, con etiqueta opcional en la columna de índice. */
export function Divider({
  label,
  background = 'cream',
  spacing = 's',
  animation = 'slide',
}: DividerProps) {
  return (
    <Section background={background} spacing={spacing}>
      <div className="page-grid items-center gap-y-3">
        {label && <p className="label text-(--tone-accent) lg:col-span-2">{label}</p>}
        <Rule
          animate={animation !== 'none'}
          className={label ? 'lg:col-span-10 lg:col-start-3' : undefined}
        />
      </div>
    </Section>
  );
}
