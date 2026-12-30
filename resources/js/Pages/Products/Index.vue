<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { BookOpen, Lock, Plus, Search } from 'lucide-vue-next';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import RowMenu from '@/Components/ui/RowMenu.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import Modal from '@/Components/ui/Modal.vue';
import Field from '@/Components/ui/Field.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import ConfirmDialog from '@/Components/ui/ConfirmDialog.vue';
import { formatMoney } from '@/lib/money';
import { plural } from '@/lib/utils';
import { useCan, usePlanLimit } from '@/lib/can';
import { openUpgrade } from '@/lib/plan';
import productsRoutes from '@/routes/products';
import type { Product, TaxCodes } from '@/types';

const can = useCan();
const props = defineProps<{
    products: Product[];
    total: number;
    /** Free plan: the ones new invoices can use; null = all */
    usableIds: number[] | null;
    q: string;
    units: string[];
    taxCodes: TaxCodes;
    currency: string;
}>();

const search = ref(props.q ?? '');
let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, (v) => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(productsRoutes.index().url, v ? { q: v } : {}, { preserveState: true, replace: true }), 300);
});

const editing = ref<Product | Record<string, never> | null>(null); // product, or {} for a new one
const open = computed({ get: () => editing.value !== null, set: (v) => !v && (editing.value = null) });
const form = useForm<{
    name: string;
    description: string;
    unit_price: number | string;
    unit: string | null;
    tax_code: string | null;
    is_active: boolean;
}>({ name: '', description: '', unit_price: '', unit: 'hour', tax_code: null, is_active: true });
function edit(p: Product | null = null) {
    form.defaults(
        p
            ? {
                  name: p.name,
                  description: p.description ?? '',
                  unit_price: p.unit_price,
                  unit: p.unit,
                  tax_code: p.tax_code,
                  is_active: p.is_active ?? true,
              }
            : { name: '', description: '', unit_price: '', unit: 'hour', tax_code: null, is_active: true },
    );
    form.reset();
    form.clearErrors();
    editing.value = p ?? {};
}
// Free plan: one product, then the upgrade prompt
const limit = usePlanLimit('products');
const over = computed(() => limit.value !== null && props.total > limit.value);
const isLocked = (p: Product) => over.value && p.is_active && !props.usableIds?.includes(p.id);
const add = () => (limit.value !== null && props.total >= limit.value ? openUpgrade('products') : edit());
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    const id = editing.value && 'id' in editing.value ? editing.value.id : null;
    if (id) form.put(productsRoutes.update(id).url, opts);
    else form.post(productsRoutes.store().url, opts);
}
const removing = ref<Product | null>(null);
const removingOpen = computed({ get: () => !!removing.value, set: (v) => !v && (removing.value = null) });
const remove = () =>
    removing.value && router.delete(productsRoutes.destroy(removing.value.id).url, { preserveScroll: true, onFinish: () => (removing.value = null) });
const taxLabel = (code: string | null) => (code ? props.taxCodes[code]?.label : 'Client’s province');
</script>

<template>
    <AuthenticatedLayout title="Products & services" subtitle="What you sell often, ready to add.">
        <template #actions
            ><button v-if="can.edit && (products.length || search)" type="button" class="btn-primary" @click="add">
                <Plus class="ic" />New product or service
            </button></template
        >

        <EmptyState
            v-if="!products.length && !search"
            :icon="BookOpen"
            title="No products or services yet"
            description="Save your usual services and products with their price and tax, so invoices take seconds."
            class="rise"
            style="--i: 1"
        >
            <button v-if="can.edit" type="button" class="btn-primary" @click="add"><Plus class="ic" />New product or service</button>
        </EmptyState>

        <section v-else class="panel rise p-0" style="--i: 1">
            <div class="flex flex-wrap items-center gap-3 p-4">
                <div class="relative min-w-48 flex-1">
                    <Search class="ic absolute top-1/2 left-3 -translate-y-1/2 text-muted-foreground" />
                    <input
                        v-model="search"
                        type="search"
                        class="field pl-10"
                        placeholder="Search products and services"
                        aria-label="Search products and services"
                    />
                </div>
                <span class="text-sm text-muted-foreground">{{
                    limit !== null && !over && !search ? `${total} of ${limit} on Free` : plural(products.length, 'item')
                }}</span>
            </div>
            <p v-if="over" class="px-4 pb-3 text-sm text-muted-foreground" data-test="over-limit">
                On Free, new invoices can use your {{ limit === 1 ? 'newest product' : `${limit} newest products` }}. The others are kept, but locked.
            </p>
            <ul>
                <li
                    v-for="p in products"
                    :key="p.id"
                    class="flex items-center gap-3 px-4 py-3 sm:py-4"
                    :class="[can.edit && 'row-tap', !p.is_active && 'opacity-60']"
                >
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 font-medium">
                            <Lock v-if="isLocked(p)" class="ic shrink-0 text-muted-foreground" role="img" aria-label="Locked on Free" />
                            <button v-if="can.edit" type="button" class="row-open" :aria-label="`Edit ${p.name}`" @click="edit(p)">
                                {{ p.name }}</button><template v-else>{{ p.name }}</template>
                            <span v-if="!p.is_active" class="badge b-draft">Hidden</span>
                        </div>
                        <div v-if="p.description" class="line-clamp-1 text-sm text-muted-foreground">{{ p.description }}</div>
                    </div>
                    <span class="hidden w-40 truncate text-xs text-muted-foreground sm:block">{{ taxLabel(p.tax_code) }}</span>
                    <span class="num text-right font-medium whitespace-nowrap sm:w-40"
                        >{{ formatMoney(p.unit_price, currency)
                        }}<span v-if="p.unit" class="text-xs font-normal text-muted-foreground"> / {{ p.unit }}</span></span
                    >
                    <RowMenu v-if="can.edit" :label="p.name" @edit="edit(p)" @delete="removing = p" />
                </li>
            </ul>
            <p v-if="!products.length" class="px-6 py-10 text-center text-sm text-muted-foreground">Nothing matches “{{ search }}”.</p>
        </section>

        <Modal v-model:open="open" :title="editing?.id ? `Edit ${editing.name}` : 'New product or service'">
            <form class="grid gap-4" @submit.prevent="save">
                <Field label="Name" for="p-name" :error="form.errors.name"
                    ><input id="p-name" v-model="form.name" class="field" required placeholder="e.g. Website design"
                /></Field>
                <Field label="Description" for="p-desc" optional :error="form.errors.description">
                    <textarea
                        id="p-desc"
                        v-model="form.description"
                        rows="2"
                        class="field"
                        placeholder="Shown under the name on the invoice"
                    ></textarea>
                </Field>
                <div class="grid gap-4 sm:grid-cols-2">
                    <Field label="Price" for="p-price" :error="form.errors.unit_price"
                        ><input id="p-price" v-model="form.unit_price" inputmode="decimal" class="field num" required placeholder="0.00"
                    /></Field>
                    <Field label="Per" for="p-unit" :error="form.errors.unit">
                        <SelectField id="p-unit" v-model="form.unit"
                            ><option :value="null">—</option>
                            <option v-for="u in units" :key="u" :value="u">{{ u }}</option></SelectField
                        >
                    </Field>
                </div>
                <Field label="Tax" for="p-tax" hint="Leave on the client’s province to charge GST/HST where they are." :error="form.errors.tax_code">
                    <SelectField id="p-tax" v-model="form.tax_code"
                        ><option :value="null">Client’s province</option>
                        <option v-for="(t, k) in taxCodes" :key="k" :value="k">{{ t.label }}</option></SelectField
                    >
                </Field>
                <label v-if="editing?.id" class="flex items-center gap-2 text-sm"
                    ><input v-model="form.is_active" type="checkbox" class="check" />Show in the invoice editor</label
                >
                <div class="flex justify-end gap-3">
                    <button type="button" class="btn-secondary" @click="editing = null">Cancel</button
                    ><button type="submit" class="btn-primary" :disabled="form.processing">{{ editing?.id ? 'Save changes' : 'Save' }}</button>
                </div>
            </form>
        </Modal>
        <ConfirmDialog
            v-model:open="removingOpen"
            :title="`Delete ${removing?.name}?`"
            description="Invoices that already use it keep their lines."
            confirm-label="Delete"
            @confirm="remove"
        />
    </AuthenticatedLayout>
</template>
