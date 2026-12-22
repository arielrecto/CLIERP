<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import TabStrip from '@/components/foundation/TabStrip.vue';

// The prototype gives every module page a tab strip of that module's pages. The sidebar already
// knows each enabled module's links, so the strip is derived from it and always matches the user's access.
const page = usePage();
const tabs = computed(() => {
    const path = new URL(page.url, 'http://x').pathname;
    const mod = (page.props.foundation?.navigation ?? []).find((m) => m.items.some((i) => i.href === path));

    return mod && mod.items.length > 1 ? mod.items.map((i) => ({ label: i.title, href: i.href })) : [];
});
</script>

<template>
    <TabStrip v-if="tabs.length" :tabs="tabs" class="mt-3" />
</template>
