<script setup lang="ts">
import { computed } from 'vue';
import { label } from '@/lib/format';

const props = defineProps<{ status: string }>();

const tone = computed(
    () =>
        ({
            active: 'bg-primary/15 text-primary',
            open: 'bg-primary/15 text-primary',
            enabled: 'bg-primary/15 text-primary',
            closed: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            inactive: 'bg-muted text-muted-foreground',
            locked: 'bg-destructive/15 text-destructive',
            approved: 'bg-primary/15 text-primary',
            received: 'bg-primary/15 text-primary',
            posted: 'bg-primary/15 text-primary',
            paid: 'bg-primary/15 text-primary',
            prepared: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
            reviewed: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
            filed: 'bg-primary/15 text-primary',
            amended: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            fully_depreciated: 'bg-muted text-muted-foreground',
            disposed: 'bg-muted text-muted-foreground',
            on_leave: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            resigned: 'bg-muted text-muted-foreground',
            unpaid: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            to_deposit: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            deposited: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
            banked: 'bg-primary/15 text-primary',
            matched: 'bg-primary/15 text-primary',
            for_approval: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            pending: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            partially_received: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            on_hold: 'bg-destructive/15 text-destructive',
            rejected: 'bg-destructive/15 text-destructive',
            cancelled: 'bg-muted text-muted-foreground',
            draft: 'bg-muted text-muted-foreground',
            expiring: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            expired: 'bg-destructive/15 text-destructive',
            upcoming: 'bg-muted text-muted-foreground',
            ended: 'bg-muted text-muted-foreground',
            invited: 'bg-muted text-muted-foreground',
            awarded: 'bg-primary/15 text-primary',
            declined: 'bg-muted text-muted-foreground',
            sent: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
            accepted: 'bg-primary/15 text-primary',
            converted: 'bg-primary/15 text-primary',
            partially_delivered: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            ready: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
            loading: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            in_transit: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
            delivered: 'bg-primary/15 text-primary',
            failed: 'bg-destructive/15 text-destructive',
            available: 'bg-primary/15 text-primary',
            on_trip: 'bg-sky-500/15 text-sky-700 dark:text-sky-300',
            maintenance: 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
            unassigned: 'bg-muted text-muted-foreground',
        })[props.status] ?? 'bg-muted text-muted-foreground',
);
</script>

<template>
    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium" :class="tone">{{ label(status) }}</span>
</template>
