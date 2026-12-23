<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { useInitials } from '@/composables/useInitials';

// The account menu in the top right corner, where people look for it in any web app.
const user = computed(() => usePage().props.auth.user);
const { getInitials } = useInitials();
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <button type="button" class="rounded-lg p-0.5 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50" aria-label="Account menu" data-testid="user-menu"><Avatar class="size-9 overflow-hidden rounded-full"><AvatarImage v-if="user.avatar" :src="user.avatar" :alt="user.name" /><AvatarFallback class="bg-primary/15 text-sm font-medium text-primary">{{ getInitials(user.name) }}</AvatarFallback></Avatar></button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="min-w-56 rounded-lg"><UserMenuContent :user="user" /></DropdownMenuContent>
    </DropdownMenu>
</template>
