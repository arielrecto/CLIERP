<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import StatusPill from '@/components/foundation/StatusPill.vue';
import { usePermissions } from '@/composables/usePermissions';
import type { ModuleRow } from '@/types';

const props = defineProps<{ modules: ModuleRow[] }>();
const { can } = usePermissions();
const page = usePage();

const groups = computed(() => {
    const map = new Map<string, ModuleRow[]>();
    props.modules.forEach((m) => map.set(m.group, [...(map.get(m.group) ?? []), m]));
    return [...map.entries()];
});

const errors = computed(() => Object.values(page.props.errors ?? {}) as string[]);
const nameOf = (key: string) => props.modules.find((m) => m.key === key)?.name ?? key;

// The checkbox flips in the browser before the server answers. If the server refuses (a missing dependency, say),
// put it back to what the server says, or the switch would look on while the module is off.
function toggle(m: ModuleRow, event: Event) {
    const box = event.target as HTMLInputElement;
    router.put(`/foundation/modules/${m.key}`, { enabled: box.checked }, { preserveScroll: true, onFinish: () => (box.checked = props.modules.find((x) => x.key === m.key)?.enabled ?? false) });
}
</script>

<template>
    <Head title="Modules" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Modules" description="Switch on only what this company uses. A module that is off disappears from the menu and its pages return 'not found'. The rest keep working." />

        <p v-if="errors.length" role="alert" class="rounded-xl bg-accent p-3 text-sm" data-testid="module-error">{{ errors[0] }}</p>

        <section v-for="[group, mods] in groups" :key="group" class="grid gap-3">
            <h2 class="text-lg font-semibold">{{ group }}</h2>
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                <article v-for="m in mods" :key="m.key" class="flex items-center justify-between gap-3 min-w-0 rounded-2xl border bg-card p-4" :data-testid="`module-${m.key}`">
                    <div class="min-w-0">
                        <h3 class="font-semibold">{{ m.name }}</h3>
                        <p class="text-xs text-muted-foreground">
                            <template v-if="m.core">Always on</template>
                            <template v-else-if="!m.installed">Not installed yet</template>
                            <template v-else-if="m.requires.length">Needs {{ m.requires.map(nameOf).join(', ') }}</template>
                            <template v-else>Works on its own</template>
                        </p>
                    </div>
                    <StatusPill v-if="m.core" status="enabled" />
                    <label v-else class="inline-flex cursor-pointer items-center gap-2 text-sm" :class="{ 'opacity-50': !m.installed }">
                        <input
                            type="checkbox" role="switch" class="size-5 accent-primary"
                            :checked="m.enabled" :disabled="!m.installed || !can('foundation.modules.configure')"
                            :aria-label="`Enable ${m.name}`"
                            @change="toggle(m, $event)"
                        >
                        {{ m.enabled ? 'On' : 'Off' }}
                    </label>
                </article>
            </div>
        </section>
    </div>
</template>
