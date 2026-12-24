<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { History } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { label } from '@/lib/format';

/**
 * A record's change history beside its sheet: who did what and when, and for an edit each field's old and new
 * value. It reloads after every visit that succeeds, so a save shows up at once.
 */
const props = defineProps<{ subject: { type: string; id: number } }>();
type Entry = { id: number; event: string; description: string; user: string | null; at: string; changes: { label: string; from: string | null; to: string | null }[] };
const entries = ref<Entry[]>([]);
const state = ref<'loading' | 'ready' | 'hidden'>('loading');

async function load() {
    const res = await fetch(`/foundation/activity/${props.subject.type}/${props.subject.id}`, { headers: { Accept: 'application/json' } });
    if (!res.ok) { state.value = 'hidden'; return; }
    entries.value = (await res.json()).entries;
    state.value = 'ready';
}
let off: (() => void) | undefined;
onMounted(() => { load(); off = router.on('success', () => load()); });
onBeforeUnmount(() => off?.());
watch(() => `${props.subject.type}:${props.subject.id}`, load);

const when = (iso: string) => new Date(iso).toLocaleString('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
</script>

<template>
    <aside v-if="state !== 'hidden'" class="rounded-3xl border bg-card p-5 xl:sticky xl:top-4 xl:max-h-[calc(100vh-2rem)] xl:overflow-y-auto" aria-label="Change history" data-testid="history">
        <h2 class="mb-3 flex items-center gap-2 border-b pb-2 text-[11px] font-semibold uppercase tracking-[0.08em] text-muted-foreground"><History class="size-3.5" />History</h2>
        <p v-if="state === 'loading'" class="text-sm text-muted-foreground">Loading…</p>
        <p v-else-if="!entries.length" class="text-sm text-muted-foreground">No changes recorded yet.</p>
        <ol v-else class="relative grid gap-4 border-l pl-4">
            <li v-for="e in entries" :key="e.id" class="relative text-sm" data-testid="history-entry">
                <span class="absolute -left-[1.3rem] top-1.5 size-2 rounded-full" :class="e.event === 'record.changed' ? 'bg-muted-foreground/50' : 'bg-primary'" />
                <p class="text-xs text-muted-foreground"><span class="font-medium text-foreground">{{ e.user ?? 'System' }}</span> · {{ when(e.at) }}</p>
                <ul v-if="e.changes.length" class="mt-1 grid gap-1">
                    <li v-for="c in e.changes" :key="c.label" class="leading-snug">
                        <span class="text-muted-foreground">{{ label(c.label.replace(/ /g, '_')) }}</span>
                        <template v-if="c.from?.includes('; ') || c.to?.includes('; ')">
                            <span v-for="(line, k) in (c.from ?? '').split('; ').filter(Boolean)" :key="`f${k}`" class="block break-words text-muted-foreground line-through decoration-muted-foreground/50">{{ line }}</span>
                            <span v-for="(line, k) in (c.to ?? '').split('; ').filter(Boolean)" :key="`t${k}`" class="block break-words font-medium">{{ line }}</span>
                        </template>
                        <span v-else class="block break-words"><span class="text-muted-foreground line-through decoration-muted-foreground/50">{{ c.from ?? '—' }}</span> → <span class="font-medium">{{ c.to ?? '—' }}</span></span>
                    </li>
                </ul>
                <p v-else class="mt-0.5 break-words">{{ e.description }}</p>
            </li>
        </ol>
    </aside>
</template>
