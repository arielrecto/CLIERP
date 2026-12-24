<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { EllipsisVertical } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import type { RecordAction } from './actions';

/**
 * The record's ⋮ menu beside the breadcrumb, on every saved record: the page's own actions first, then Delete in
 * red. Reset to draft / Reopen leads when the record has moved on. Delete archives the record (restorable from
 * Deleted records); a choice that is not possible now is greyed out with the reason.
 */
const props = defineProps<{ actions: RecordAction[]; subject: { type: string; id: number } }>();

const plain = computed(() => props.actions.filter((a) => a.when !== false));
type Option = { label: string; allowed: boolean; reason: string | null };
const deletion = ref<{ allowed: boolean; reason: string | null } | null>(null);
const reopening = ref<Option | null>(null);
const base = () => `/foundation/records/${props.subject.type}/${props.subject.id}`;
const ask = async <T,>(path: string, fallback: T): Promise<T> => {
    const res = await fetch(base() + path, { headers: { Accept: 'application/json' } });
    return res.ok ? await res.json() : fallback;
};
// Delete and Reset to draft depend on the record's state right now, so they are asked for each time the menu opens.
async function opened(open: boolean) {
    if (!open) return;
    deletion.value = null;
    const [d, r] = await Promise.all([
        ask('/deletion', { allowed: false, reason: 'Could not check whether this can be deleted.' }),
        ask<{ option: Option | null }>('/reopening', { option: null }),
    ]);
    deletion.value = d;
    reopening.value = r.option;
}
const reopen = computed<RecordAction | null>(() => reopening.value && {
    label: reopening.value.label, testid: 'reopen-record', confirm: 'It goes back to draft so it can change, then through its steps again. What happened before stays in its history.',
    run: () => router.post(base() + '/reopen', {}, { preserveScroll: true, onError: (e) => (failed.value = e.reopen ?? 'Could not reopen this.') }),
});

const del: RecordAction = {
    label: 'Delete', testid: 'delete-record', danger: true, confirm: 'It leaves the lists but stays on file, with its history.',
    run: () => router.delete(base(), { onError: (e) => (failed.value = e.delete ?? 'Could not delete this.') }),
};
const failed = ref<string | null>(null);
const asking = ref<RecordAction | null>(null);
function choose(a: RecordAction) {
    failed.value = null;
    if (a.confirm) asking.value = a;
    else a.run();
}
function confirmed() {
    const a = asking.value;
    asking.value = null;
    a?.run();
}
</script>

<template>
    <DropdownMenu @update:open="opened">
        <DropdownMenuTrigger as-child>
            <Button variant="ghost" size="icon" class="size-8 rounded-full" aria-label="More actions" data-testid="record-menu"><EllipsisVertical class="size-4" /></Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start" class="w-64">
            <template v-if="reopen">
                <DropdownMenuItem :disabled="!reopening?.allowed" data-testid="reopen-record" @select="choose(reopen)">{{ reopen.label }}</DropdownMenuItem>
                <p v-if="!reopening?.allowed" class="px-2 pb-1.5 text-xs text-muted-foreground" data-testid="reopen-reason">{{ reopening?.reason }}</p>
            </template>
            <DropdownMenuItem v-for="a in plain" :key="a.testid" :data-testid="a.testid" @select="choose(a)">{{ a.label }}</DropdownMenuItem>
            <DropdownMenuSeparator v-if="plain.length || reopen" />
            <DropdownMenuItem variant="destructive" :disabled="!deletion?.allowed" data-testid="delete-record" @select="choose(del)">Delete</DropdownMenuItem>
            <p v-if="deletion && !deletion.allowed" class="px-2 pb-1.5 text-xs text-muted-foreground" data-testid="delete-reason">{{ deletion.reason }}</p>
        </DropdownMenuContent>
    </DropdownMenu>
    <p v-if="failed" class="text-sm text-destructive" role="alert">{{ failed }}</p>
    <Dialog :open="!!asking" @update:open="(o) => { if (!o) asking = null; }">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>{{ asking?.label }}?</DialogTitle>
                <DialogDescription>{{ asking?.confirm }}</DialogDescription>
            </DialogHeader>
            <DialogFooter>
                <Button variant="outline" @click="asking = null">Keep it</Button>
                <Button :variant="asking?.danger ? 'destructive' : 'default'" data-testid="confirm-action" @click="confirmed">{{ asking?.label }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
