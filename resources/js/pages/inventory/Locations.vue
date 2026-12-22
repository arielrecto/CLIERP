<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { LayoutGrid, MapPin, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import FormField from '@/components/foundation/FormField.vue';
import NativeSelect from '@/components/foundation/NativeSelect.vue';
import PageHeader from '@/components/foundation/PageHeader.vue';
import SectionCard from '@/components/foundation/SectionCard.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';

type Item = { product_id: number; sku: string | null; name: string | null; unit: string | null; quantity: string };
type Bin = { id: number; code: string; zone_id: number | null; aisle: string; section: string; level: string; bin: string; active: boolean; items: Item[] };
const props = defineProps<{
    warehouses: { id: number; code: string; name: string }[]; warehouse: { id: number; code: string; name: string } | null;
    zones: { id: number; code: string; name: string; purpose: string | null }[]; bins: Bin[];
    awaiting: { product_id: number; sku: string | null; name: string | null; unit: string | null; quantity: string }[]; maxNewBins: number;
}>();
const { can } = usePermissions();
const n = (v: string) => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 });
const pick = (id: string | number | null | undefined) => router.get('/inventory/locations', { warehouse: String(id ?? '') }, { preserveState: false });

// Map: one block per aisle; rows are levels (top shelf first), columns are section then bin.
const q = ref('');
const aisles = computed(() => {
    const out: Record<string, Bin[]> = {};
    for (const b of props.bins) (out[b.aisle] ??= []).push(b);
    return Object.entries(out).map(([aisle, bins]) => {
        const levels = [...new Set(bins.map((b) => b.level))].sort().reverse();
        const cols = [...new Set(bins.map((b) => `${b.section}-${b.bin}`))].sort();
        return { aisle, levels, cols, at: (lvl: string, col: string) => bins.find((b) => b.level === lvl && `${b.section}-${b.bin}` === col) };
    });
});
const term = computed(() => q.value.trim().toLowerCase());
const matches = (b: Bin) => term.value !== '' && b.items.some((i) => `${i.sku} ${i.name}`.toLowerCase().includes(term.value));
const found = computed(() => props.bins.filter(matches));
const tone = (b: Bin | undefined) => (!b ? 'invisible' : !b.active ? 'bg-muted/40 line-through opacity-50' : matches(b) ? 'bg-[#d9a5b3] text-[#3a1f28] ring-2 ring-[#8a4b5c]' : b.items.length ? 'bg-primary/30' : 'bg-muted');
const selected = ref<Bin | null>(null);
const current = computed(() => props.bins.find((b) => b.id === selected.value?.id) ?? null);
const used = computed(() => props.bins.filter((b) => b.active && b.items.length).length);
const active = computed(() => props.bins.filter((b) => b.active).length);

const zoneOpen = ref(false);
const zoneForm = useForm({ code: '', name: '', purpose: '' });
const saveZone = () => props.warehouse && zoneForm.transform((d) => ({ ...d, purpose: d.purpose || null })).post(`/inventory/warehouses/${props.warehouse.id}/zones`, { preserveScroll: true, onSuccess: () => { zoneOpen.value = false; zoneForm.reset(); } });

const genOpen = ref(false);
const genForm = useForm({ zone_id: '', aisles: 'A', sections: '4', levels: '3', bins: '2' });
const generate = () => props.warehouse && genForm.transform((d) => ({ ...d, zone_id: d.zone_id || null })).post(`/inventory/warehouses/${props.warehouse.id}/bins`, { preserveScroll: true, onSuccess: () => (genOpen.value = false) });
const preview = computed(() => genForm.aisles.split(',').filter((a) => a.trim()).length * Number(genForm.sections || 0) * Number(genForm.levels || 0) * Number(genForm.bins || 0));

const putForm = useForm({ bin_id: '', product_id: '', quantity: '' });
const putOpen = ref(false);
function startPut(product_id: number, quantity: string) { putForm.reset(); putForm.clearErrors(); putForm.product_id = String(product_id); putForm.quantity = quantity; putForm.bin_id = String(selected.value?.id ?? ''); putOpen.value = true; }
const put = () => putForm.post('/inventory/locations/put-away', { preserveScroll: true, onSuccess: () => (putOpen.value = false) });
const binOptions = computed(() => [{ value: '', label: 'Choose a bin…' }, ...props.bins.filter((b) => b.active).map((b) => ({ value: String(b.id), label: b.code }))]);

const moveForm = useForm({ from_id: '', to_id: '', product_id: '', quantity: '' });
const moveOpen = ref(false);
function startMove(b: Bin, i: Item) { moveForm.reset(); moveForm.clearErrors(); moveForm.from_id = String(b.id); moveForm.product_id = String(i.product_id); moveForm.quantity = i.quantity; moveOpen.value = true; }
const move = () => moveForm.post('/inventory/locations/move', { preserveScroll: true, onSuccess: () => (moveOpen.value = false) });
const retire = (b: Bin) => router.post(`/inventory/bins/${b.id}/retire`, {}, { preserveScroll: true });
const zoneName = (id: number | null) => props.zones.find((z) => z.id === id)?.name ?? 'No zone';
</script>

<template>
    <Head title="Bin locations" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <PageHeader title="Bin locations" description="Every shelf position has an address: aisle, section, level and bin, for example A-02-03-01. Put received goods away into a bin so pickers know exactly where to go.">
            <NativeSelect v-if="warehouses.length > 1" :model-value="String(warehouse?.id ?? '')" aria-label="Warehouse" class="w-56" :options="warehouses.map((w) => ({ value: String(w.id), label: `${w.code} · ${w.name}` }))" @update:model-value="pick" />
            <Button v-if="warehouse && can('inventory.locations.configure')" variant="outline" data-testid="add-zone" @click="zoneOpen = true"><MapPin /> Add zone</Button>
            <Button v-if="warehouse && can('inventory.locations.configure')" data-testid="make-bins" @click="genOpen = true"><LayoutGrid /> Make bins</Button>
        </PageHeader>

        <p v-if="!warehouse" class="rounded-2xl border bg-card p-6 text-center text-sm text-muted-foreground">Add a warehouse first.</p>
        <template v-else>
            <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
                <SectionCard :title="`Warehouse map, ${warehouse.name}`" :subtitle="`${used} of ${active} bins in use`">
                    <div class="mb-3 grid gap-2 sm:grid-cols-2">
                        <Input v-model="q" type="search" placeholder="Find a product by name or SKU" aria-label="Find a product" data-testid="find-product" />
                        <p v-if="term" class="self-center text-sm text-muted-foreground" data-testid="found">{{ found.length ? `In ${found.map((b) => b.code).join(', ')}` : 'Not in any bin' }}</p>
                    </div>
                    <p v-if="!bins.length" class="text-sm text-muted-foreground">No bins yet. Use Make bins to lay out the aisles.</p>
                    <div v-for="a in aisles" :key="a.aisle" class="mb-5">
                        <h3 class="mb-1.5 text-sm font-semibold">Aisle {{ a.aisle }}</h3>
                        <div class="overflow-x-auto"><div class="inline-grid gap-1" :style="{ gridTemplateColumns: `3rem repeat(${a.cols.length}, 2.6rem)` }">
                            <template v-for="lvl in a.levels" :key="lvl">
                                <span class="self-center text-xs text-muted-foreground">L{{ lvl }}</span>
                                <button v-for="c in a.cols" :key="c" type="button" class="grid h-9 place-items-center rounded-md text-[10px] leading-none transition" :class="[tone(a.at(lvl, c)), selected?.id === a.at(lvl, c)?.id ? 'outline outline-2 outline-primary' : '']" :disabled="!a.at(lvl, c)" :title="a.at(lvl, c)?.code" :data-testid="a.at(lvl, c) ? `bin-${a.at(lvl, c)?.code}` : undefined" @click="selected = a.at(lvl, c) ?? null">{{ c }}</button>
                            </template>
                        </div></div>
                    </div>
                    <p v-if="bins.length" class="flex flex-wrap gap-4 text-xs text-muted-foreground"><span><i class="mr-1 inline-block size-3 rounded bg-primary/30 align-middle" />Has stock</span><span><i class="mr-1 inline-block size-3 rounded bg-muted align-middle" />Empty</span><span><i class="mr-1 inline-block size-3 rounded bg-[#d9a5b3] align-middle" />Matches your search</span>Each square is section-bin on that level.</p>
                </SectionCard>

                <div class="flex flex-col gap-4">
                    <SectionCard :title="current ? `Bin ${current.code}` : 'Bin contents'" :subtitle="current ? zoneName(current.zone_id) : undefined">
                        <p v-if="!current" class="text-sm text-muted-foreground">Click a bin on the map to see what is stored there.</p>
                        <template v-else>
                            <ul class="grid gap-2 text-sm" data-testid="bin-contents">
                                <li v-for="i in current.items" :key="i.product_id" class="flex items-center justify-between gap-2 rounded-xl bg-muted/50 px-3 py-2"><span><b>{{ i.name }}</b><span class="block font-mono text-xs text-muted-foreground">{{ i.sku }}</span></span><span class="flex items-center gap-2 tabular-nums">{{ n(i.quantity) }} {{ i.unit }}<Button v-if="can('inventory.locations.putaway')" size="sm" variant="ghost" @click="startMove(current, i)">Move</Button></span></li>
                                <li v-if="!current.items.length" class="text-muted-foreground">Empty.</li>
                            </ul>
                            <Button v-if="can('inventory.locations.configure')" size="sm" variant="ghost" class="mt-2" @click="retire(current)">{{ current.active ? 'Retire this bin' : 'Reopen this bin' }}</Button>
                        </template>
                    </SectionCard>
                    <SectionCard title="Awaiting put-away" subtitle="On hand, but in no bin yet">
                        <ul class="grid gap-2 text-sm" data-testid="awaiting">
                            <li v-for="a in awaiting" :key="a.product_id" class="flex items-center justify-between gap-2 rounded-xl bg-muted/50 px-3 py-2"><span><b>{{ a.name }}</b><span class="block font-mono text-xs text-muted-foreground">{{ a.sku }}</span></span><span class="flex items-center gap-2 tabular-nums">{{ n(a.quantity) }} {{ a.unit }}<Button v-if="can('inventory.locations.putaway') && bins.length" size="sm" :data-testid="`putaway-${a.sku}`" @click="startPut(a.product_id, a.quantity)">Put away</Button></span></li>
                            <li v-if="!awaiting.length" class="text-muted-foreground">Everything on hand has a bin.</li>
                        </ul>
                    </SectionCard>
                </div>
            </div>

            <SectionCard title="Zones" subtitle="Warehouse › zone › aisle › section › level › bin">
                <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="z in zones" :key="z.id" class="rounded-xl border p-3 text-sm"><b>{{ z.code }}</b> {{ z.name }}<span v-if="z.purpose" class="block text-xs text-muted-foreground">{{ z.purpose }}</span><span class="block text-xs text-muted-foreground">{{ bins.filter((b) => b.zone_id === z.id).length }} bins</span></li>
                    <li v-if="!zones.length" class="text-sm text-muted-foreground">No zones yet. Zones group aisles, like Dry goods or Feeds.</li>
                </ul>
            </SectionCard>
        </template>

        <Dialog v-model:open="zoneOpen">
            <DialogContent class="sm:max-w-md"><DialogHeader><DialogTitle>Add a zone</DialogTitle><DialogDescription>An area of the warehouse with one purpose, such as Dry goods or the receiving dock.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="saveZone">
                    <div class="grid grid-cols-[6rem_1fr] gap-4"><FormField label="Code" for="z-code" :error="zoneForm.errors.code"><Input id="z-code" v-model="zoneForm.code" maxlength="10" required /></FormField><FormField label="Name" for="z-name" :error="zoneForm.errors.name"><Input id="z-name" v-model="zoneForm.name" required /></FormField></div>
                    <FormField label="Used for" for="z-purpose"><Input id="z-purpose" v-model="zoneForm.purpose" /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="zoneOpen = false">Cancel</Button><Button type="submit" :disabled="zoneForm.processing" data-testid="save-zone">Save</Button></DialogFooter>
                </form></DialogContent>
        </Dialog>

        <Dialog v-model:open="genOpen">
            <DialogContent class="sm:max-w-md"><DialogHeader><DialogTitle>Make bins</DialogTitle><DialogDescription>Each aisle gets this many sections, each with this many levels, each with this many bins. Existing bins are left alone.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="generate">
                    <FormField label="Aisles (comma-separated)" for="g-aisles" :error="genForm.errors.aisles"><Input id="g-aisles" v-model="genForm.aisles" placeholder="A, B" required /></FormField>
                    <FormField label="Zone" for="g-zone"><NativeSelect id="g-zone" v-model="genForm.zone_id" :options="[{ value: '', label: 'No zone' }, ...zones.map((z) => ({ value: String(z.id), label: `${z.code} · ${z.name}` }))]" /></FormField>
                    <div class="grid grid-cols-3 gap-4">
                        <FormField label="Sections" for="g-sec"><Input id="g-sec" v-model="genForm.sections" type="number" min="1" max="99" required /></FormField>
                        <FormField label="Levels" for="g-lvl"><Input id="g-lvl" v-model="genForm.levels" type="number" min="1" max="99" required /></FormField>
                        <FormField label="Bins per level" for="g-bin"><Input id="g-bin" v-model="genForm.bins" type="number" min="1" max="99" required /></FormField>
                    </div>
                    <p class="text-sm text-muted-foreground">This makes up to {{ preview }} bins, like A-01-01-01. The most at once is {{ maxNewBins }}.</p>
                    <DialogFooter><Button type="button" variant="outline" @click="genOpen = false">Cancel</Button><Button type="submit" :disabled="genForm.processing" data-testid="save-bins"><Plus /> Make bins</Button></DialogFooter>
                </form></DialogContent>
        </Dialog>

        <Dialog v-model:open="putOpen">
            <DialogContent class="sm:max-w-md"><DialogHeader><DialogTitle>Put away</DialogTitle><DialogDescription>Choose the bin, and how much of the waiting stock goes into it.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="put">
                    <FormField label="Bin" for="p-bin" :error="putForm.errors.bin_id"><NativeSelect id="p-bin" v-model="putForm.bin_id" :options="binOptions" /></FormField>
                    <FormField label="Quantity" for="p-qty" :error="putForm.errors.quantity"><Input id="p-qty" v-model="putForm.quantity" type="number" min="0" step="0.0001" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="putOpen = false">Cancel</Button><Button type="submit" :disabled="putForm.processing || !putForm.bin_id" data-testid="save-putaway">Put away</Button></DialogFooter>
                </form></DialogContent>
        </Dialog>

        <Dialog v-model:open="moveOpen">
            <DialogContent class="sm:max-w-md"><DialogHeader><DialogTitle>Move to another bin</DialogTitle><DialogDescription>Same warehouse only. Use a stock transfer to go to another warehouse.</DialogDescription></DialogHeader>
                <form class="grid gap-4" @submit.prevent="move">
                    <FormField label="To bin" for="m-bin" :error="moveForm.errors.to_id"><NativeSelect id="m-bin" v-model="moveForm.to_id" :options="binOptions" /></FormField>
                    <FormField label="Quantity" for="m-qty" :error="moveForm.errors.quantity"><Input id="m-qty" v-model="moveForm.quantity" type="number" min="0" step="0.0001" required /></FormField>
                    <DialogFooter><Button type="button" variant="outline" @click="moveOpen = false">Cancel</Button><Button type="submit" :disabled="moveForm.processing || !moveForm.to_id" data-testid="save-move">Move</Button></DialogFooter>
                </form></DialogContent>
        </Dialog>
    </div>
</template>
