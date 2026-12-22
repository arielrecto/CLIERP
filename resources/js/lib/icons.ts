import { Blocks, Box, Building2, CalendarRange, Hash, History, ShieldCheck, Users } from '@lucide/vue';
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
};

export const iconFor = (name?: string): LucideIcon => (name && icons[name]) || Box;
