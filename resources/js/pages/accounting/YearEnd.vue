<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { CheckCircle2, CircleAlert } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { formatMoney } from '@/lib/format';

const props = defineProps<{ year: number; surplusAccount: string; checklist: { items: { label: string; ok: boolean; detail: string }[]; ready: boolean; closed: boolean; net: string } }>();
const { can } = usePermissions();
const year = ref(String(props.year));
const show = () => router.get('/accounting/year-end', { year: year.value }, { preserveState: false, replace: true });
const form = useForm({ year: props.year });
const close = () => form.post('/accounting/year-end', { preserveScroll: true });
</script>

<template>
    <Head title="Year-end close" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Year-end close" description="Check the books, then post one closing entry that moves the year's surplus or loss into Undivided Net Surplus." />
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="show">
            <FormField label="Year" for="ye-year"><Input id="ye-year" v-model="year" type="number" min="2000" max="2100" class="w-32" /></FormField>
            <Button type="submit" variant="outline" data-testid="show-year">Show</Button>
        </form>
        <ul class="grid gap-2" data-testid="checklist">
            <li v-for="i in checklist.items" :key="i.label" class="flex items-start gap-3 rounded-2xl border bg-card p-3 text-sm">
                <CheckCircle2 v-if="i.ok" class="mt-0.5 size-4 text-primary" aria-label="Done" /><CircleAlert v-else class="mt-0.5 size-4 text-amber-600" aria-label="Needs attention" />
                <span><b>{{ i.label }}</b><br /><span class="text-muted-foreground">{{ i.detail }}</span></span>
            </li>
        </ul>
        <p class="text-sm">Net surplus (loss) for {{ year }}: <b data-testid="year-net">{{ formatMoney(Number(checklist.net)) }}</b>. It goes to account {{ surplusAccount }}. Fund allocations, interest on share capital and patronage refunds follow your bylaws and are posted afterwards.</p>
        <p v-if="checklist.closed" class="rounded-2xl border bg-card p-4 text-sm text-primary" role="status" data-testid="closed">{{ year }} has been closed.</p>
        <div v-else-if="can('accounting.yearend.close')" class="grid gap-2">
            <Button class="w-fit" :disabled="!checklist.ready || form.processing" data-testid="close-year" @click="close">Post the closing entry for {{ year }}</Button>
            <p v-if="form.errors.year" class="text-sm text-destructive" role="alert">{{ form.errors.year }}</p>
        </div>
    </div>
</template>
