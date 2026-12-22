<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import PageHeader from '@/components/foundation/PageHeader.vue';
import Pagination from '@/components/foundation/Pagination.vue';
import { formatMoney } from '@/lib/format';
import type { Paginated } from '@/types';

type Note = { id: number; number: string; invoice: string; customer: string; date: string; reason: string; subtotal: string; tax: string; total: string };
defineProps<{ notes: Paginated<Note> }>();
</script>

<template>
    <Head title="Credit notes" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Credit notes" description="Goods taken back or price allowances on posted invoices. Issue one from the invoice." />
        <div class="overflow-x-auto rounded-2xl border bg-card">
            <table class="w-full text-sm">
                <thead class="text-left text-muted-foreground"><tr><th class="p-3">Number</th><th class="p-3">Invoice</th><th class="p-3">Customer</th><th class="p-3">Date</th><th class="p-3">Reason</th><th class="p-3 text-right">Total</th></tr></thead>
                <tbody>
                    <tr v-for="n in notes.data" :key="n.id" class="border-t" :data-testid="`note-${n.number}`">
                        <td class="p-3 font-medium">{{ n.number }}</td><td class="p-3">{{ n.invoice }}</td><td class="p-3">{{ n.customer }}</td><td class="p-3">{{ n.date }}</td><td class="p-3">{{ n.reason }}</td>
                        <td class="p-3 text-right tabular-nums">{{ formatMoney(Number(n.total)) }}</td>
                    </tr>
                    <tr v-if="!notes.data.length"><td colspan="6" class="p-6 text-center text-muted-foreground">No credit notes yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :page="notes" />
    </div>
</template>
