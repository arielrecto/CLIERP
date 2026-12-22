<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { LayoutGrid } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import CompanySwitcher from '@/components/CompanySwitcher.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { iconFor } from '@/lib/icons';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const page = usePage();

const mainNavItems: NavItem[] = [{ title: 'Dashboard', href: dashboard(), icon: LayoutGrid }];

// One group per module the company has switched on; a module that is off never appears.
const moduleGroups = computed(() =>
    (page.props.foundation?.navigation ?? []).map((m) => ({
        key: m.key,
        label: m.name,
        items: m.items.map((i): NavItem => ({ title: i.title, href: i.href, icon: iconFor(i.icon ?? m.icon) })),
    })),
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child class="h-16">
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <CompanySwitcher />
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" label="Home" />
            <NavMain v-for="g in moduleGroups" :key="g.key" :items="g.items" :label="g.label" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
