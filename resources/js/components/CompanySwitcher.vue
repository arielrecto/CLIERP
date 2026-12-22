<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const foundation = computed(() => page.props.foundation);

function switchTo(event: Event) {
    const id = Number((event.target as HTMLSelectElement).value);
    router.post('/foundation/company/switch', { company_id: id }, { preserveScroll: true });
}
</script>

<template>
    <div v-if="foundation" class="px-2 group-data-[collapsible=icon]:hidden">
        <label class="sr-only" for="company-switcher">Company</label>
        <select
            v-if="foundation.companies.length"
            id="company-switcher"
            :value="foundation.company?.id"
            class="h-9 w-full rounded-md border border-sidebar-border bg-card px-2 text-sm font-medium"
            @change="switchTo"
        >
            <option v-for="c in foundation.companies" :key="c.id" :value="c.id">{{ c.name }}</option>
        </select>
        <p v-else class="px-2 text-xs text-muted-foreground">No company yet</p>
    </div>
</template>
