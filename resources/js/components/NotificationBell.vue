<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { computed } from 'vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';

// Items waiting on someone, the same list the Dashboard shows under "Needs attention".
const page = usePage();
const items = computed(() => page.props.notifications ?? []);
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button variant="ghost" size="icon" class="relative" :aria-label="items.length ? `Notifications, ${items.length} waiting` : 'Notifications'" data-testid="notification-bell">
                <Bell class="size-5" />
                <span v-if="items.length" class="absolute -right-0.5 -top-0.5 grid min-w-4.5 place-items-center rounded-full bg-destructive px-1 text-[10px] font-semibold leading-4.5 text-white" data-testid="notification-count">{{ items.length }}</span>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-80 max-w-[calc(100vw-2rem)]">
            <DropdownMenuLabel>Notifications</DropdownMenuLabel>
            <DropdownMenuSeparator />
            <p v-if="!items.length" class="px-2 py-6 text-center text-sm text-muted-foreground">You are all caught up.</p>
            <DropdownMenuItem v-for="(n, i) in items" :key="i" as-child>
                <component :is="n.href ? Link : 'div'" :href="n.href" class="flex cursor-pointer items-start justify-between gap-3">
                    <span class="min-w-0"><b class="block text-sm font-medium">{{ n.title }}</b><small class="block text-muted-foreground">{{ n.detail }}</small></span>
                    <StatusPill :status="n.status" class="shrink-0" />
                </component>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
