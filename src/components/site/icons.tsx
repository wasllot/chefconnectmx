import {
  BadgeCheck,
  BadgeDollarSign,
  CalendarCheck,
  Camera,
  ChefHat,
  CircleAlert,
  Clock,
  CreditCard,
  FileCheck,
  Gift,
  HandCoins,
  House,
  IdCard,
  Landmark,
  MapPin,
  Martini,
  MessagesSquare,
  RefreshCcw,
  Scale,
  ShieldCheck,
  Sparkles,
  Star,
  Users,
  UtensilsCrossed,
  Wine,
} from 'lucide-react';

/**
 * Catálogo cerrado de iconos de línea (el builder elige un nombre, no sube SVG). Trazo fino de 1.25 en dorado según el
 * tono de la sección.
 */
const ICONS = {
  chef: ChefHat,
  cocktail: Martini,
  wine: Wine,
  shield: ShieldCheck,
  verified: BadgeCheck,
  calendar: CalendarCheck,
  card: CreditCard,
  star: Star,
  map: MapPin,
  message: MessagesSquare,
  camera: Camera,
  price: BadgeDollarSign,
  clock: Clock,
  id: IdCard,
  home: House,
  file: FileCheck,
  bank: Landmark,
  users: Users,
  sparkles: Sparkles,
  refresh: RefreshCcw,
  alert: CircleAlert,
  dinner: UtensilsCrossed,
  coins: HandCoins,
  scale: Scale,
  gift: Gift,
} as const;

export type IconName = keyof typeof ICONS;

export function LineIcon({ name, className }: { name: IconName; className?: string }) {
  const Icon = ICONS[name];
  return <Icon aria-hidden="true" strokeWidth={1.25} className={className ?? 'h-7 w-7'} />;
}
