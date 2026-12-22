<script setup lang="ts">
import ModuleTabs from '@/components/foundation/ModuleTabs.vue';

defineProps<{ title: string; description?: string }>();
</script>

<template>
    <div>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1 class="font-heading text-2xl font-semibold tracking-tight">{{ title }}</h1>
                <p v-if="description" class="mt-1 max-w-3xl text-sm text-muted-foreground">{{ description }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2"><slot /></div>
        </div>
        <ModuleTabs />
    </div>
</template>
