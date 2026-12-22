import { ArrowLeftRight, BadgeCheck, ClipboardList, PackageCheck, Receipt, ShoppingCart, Banknote, Blocks, BookOpen, BookText, Box, Boxes, Building2, CalendarRange, Contact, FileQuestion, Gauge, Hash, History, MapPin, ShoppingBag, Tag, Truck, CalendarDays, Undo2, RefreshCw, ClipboardCheck, TrendingDown, Landmark, Package, Percent, Ruler, Scale, ShieldCheck, Users, Wallet, Warehouse } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';

/** Modules name icons as plain strings in PHP; this maps them to components. Unknown names fall back to a box. */
const icons: Record<string, LucideIcon> = {
    building: Building2,
    users: Users,
    shield: ShieldCheck,
    blocks: Blocks,
    calendar: CalendarRange,
    hash: Hash,
    history: History,
    wallet: Wallet,
    banknote: Banknote,
    contact: Contact,
    'file-question': FileQuestion,
    gauge: Gauge,
    undo: Undo2,
    'map-pin': MapPin,
    truck: Truck,
    'shopping-bag': ShoppingBag,
    tag: Tag,
    'calendar-days': CalendarDays,
    'refresh-cw': RefreshCw,
    'clipboard-check': ClipboardCheck,
    'trending-down': TrendingDown,
    package: Package,
    ruler: Ruler,
    landmark: Landmark,
    percent: Percent,
    'book-open': BookOpen,
    'book-text': BookText,
    scale: Scale,
    warehouse: Warehouse,
    boxes: Boxes,
    'badge-check': BadgeCheck,
    'clipboard-list': ClipboardList,
    'package-check': PackageCheck,
    receipt: Receipt,
    'shopping-cart': ShoppingCart,
    'arrow-left-right': ArrowLeftRight,
};

export const iconFor = (name?: string): LucideIcon => (name && icons[name]) || Box;
