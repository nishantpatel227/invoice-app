<script setup lang="ts">
// First sign-in: the business name, where it is (for taxes) and a logo, then straight into the first invoice
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { ArrowRight, ImagePlus, X } from 'lucide-vue-next';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Field from '@/Components/ui/Field.vue';
import SelectField from '@/Components/ui/SelectField.vue';
import setupRoutes from '@/routes/setup';

const props = defineProps<{
    business: { name: string; province: string | null; country: string | null; logo_url: string | null };
    provinces: Record<string, string>;
}>();

const browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone ?? '';
const form = useForm({
    name: props.business.name,
    province: props.business.province ?? '',
    outside_canada: !!props.business.country && !['canada', 'ca'].includes(props.business.country.toLowerCase()),
    country: props.business.country && props.business.country.toLowerCase() !== 'canada' ? props.business.country : '',
    currency: '',
    tax_name: '',
    tax_rate: '',
    logo: null as File | null,
    timezone: browserZone,
});

const logoInput = ref<HTMLInputElement | null>(null);
const preview = ref<string | null>(props.business.logo_url);
function pickLogo(e: Event) {
    const file = (e.target as HTMLInputElement).files?.[0] ?? null;
    form.logo = file;
    preview.value = file ? URL.createObjectURL(file) : props.business.logo_url;
}
function clearLogo() {
    form.logo = null;
    preview.value = null;
    if (logoInput.value) logoInput.value.value = '';
}

const taxHint = computed(() =>
    form.outside_canada ? 'Add your sales tax or VAT if you charge one. You can change it any time.' : 'We’ll fill in GST, HST, PST or QST for you.',
);

const submit = () => form.post(setupRoutes.store().url); // sent as multipart only when a logo is attached
const skip = () => router.post(setupRoutes.skip().url, { timezone: browserZone });
</script>

<template>
    <GuestLayout title="Set up your business" subtitle="This goes on every invoice. It takes a minute, and you can change it later.">
        <form class="grid gap-stack" novalidate @submit.prevent="submit">
            <Field label="Business name" for="s-name" :error="form.errors.name">
                <input id="s-name" v-model="form.name" class="field" required autocomplete="organization" placeholder="e.g. Alex Martin Design" />
            </Field>

            <div class="grid gap-3">
                <Field v-if="!form.outside_canada" label="Province or territory" for="s-prov" :error="form.errors.province" :hint="taxHint">
                    <SelectField id="s-prov" v-model="form.province">
                        <option value="" disabled>Choose one</option>
                        <option v-for="(name, code) in provinces" :key="code" :value="code">{{ name }}</option>
                    </SelectField>
                </Field>
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="form.outside_canada" type="checkbox" class="check" />
                    My business is outside Canada
                </label>
            </div>

            <div v-if="form.outside_canada" class="well grid gap-4 p-4">
                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_7rem]">
                    <Field label="Country" for="s-country" :error="form.errors.country">
                        <input id="s-country" v-model="form.country" class="field" autocomplete="country-name" />
                    </Field>
                    <Field label="Currency" for="s-cur" :error="form.errors.currency">
                        <input id="s-cur" v-model="form.currency" class="field uppercase" maxlength="3" placeholder="USD" />
                    </Field>
                </div>
                <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_7rem]">
                    <Field label="Tax name" for="s-taxname" :error="form.errors.tax_name" :hint="taxHint">
                        <input id="s-taxname" v-model="form.tax_name" class="field" maxlength="40" placeholder="VAT, Sales tax…" />
                    </Field>
                    <Field label="Rate" for="s-taxrate" :error="form.errors.tax_rate">
                        <div class="relative">
                            <input id="s-taxrate" v-model="form.tax_rate" inputmode="decimal" class="field num pr-7" placeholder="0" /><span
                                class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 text-sm text-muted-foreground"
                                >%</span
                            >
                        </div>
                    </Field>
                </div>
            </div>

            <div>
                <span class="lbl">Logo <span class="font-normal text-muted-foreground">(optional)</span></span>
                <div class="flex items-center gap-3">
                    <div class="grid h-16 w-28 place-items-center rounded-md border border-dashed border-border bg-muted/40">
                        <img v-if="preview" :src="preview" alt="Your logo" class="max-h-14 max-w-24 object-contain" />
                        <ImagePlus v-else class="h-5 w-5 text-muted-foreground" />
                    </div>
                    <input
                        ref="logoInput"
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        class="sr-only"
                        aria-label="Logo"
                        @change="pickLogo"
                    />
                    <button type="button" class="btn-secondary btn-sm" @click="logoInput?.click()">{{ preview ? 'Change' : 'Upload' }}</button>
                    <button v-if="form.logo" type="button" class="btn-ghost btn-sm" @click="clearLogo"><X class="ic" />Remove</button>
                </div>
                <p v-if="form.errors.logo" class="err" role="alert">{{ form.errors.logo }}</p>
                <p v-else class="mt-1.5 text-xs text-muted-foreground">PNG, JPG or WebP, up to 2 MB.</p>
            </div>

            <div class="mt-2 flex flex-wrap items-center gap-3">
                <button type="submit" class="btn-primary" :disabled="form.processing">Create my first invoice<ArrowRight class="ic" /></button>
                <button type="button" class="btn-ghost text-muted-foreground" @click="skip">Skip for now</button>
            </div>
        </form>
    </GuestLayout>
</template>
