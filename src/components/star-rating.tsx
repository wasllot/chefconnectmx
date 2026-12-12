/**
 * Estrellas de 1 a 5 (con medias estrellas redondeadas al entero más cercano para mantenerlo simple). Dorado según el
 * tono: brand-700 sobre claro (el brand-500 no llega a 3:1 sobre crema), brand-400 sobre oscuro.
 */
export function StarRating({ value, label }: { value: number; label: string }) {
  const filled = Math.round(value);
  return (
    <span
      className="inline-flex items-center gap-0.5 text-(--tone-accent,var(--color-brand-700))"
      role="img"
      aria-label={label}
    >
      {[1, 2, 3, 4, 5].map((star) => (
        <svg
          key={star}
          viewBox="0 0 20 20"
          className="h-4 w-4"
          fill={star <= filled ? 'currentColor' : 'none'}
          stroke="currentColor"
          strokeWidth="1.5"
        >
          <path
            d="m10 1.8 2.5 5.2 5.7.8-4.1 4 1 5.7L10 14.8 4.9 17.5l1-5.7-4.1-4 5.7-.8L10 1.8Z"
            strokeLinejoin="round"
          />
        </svg>
      ))}
    </span>
  );
}
