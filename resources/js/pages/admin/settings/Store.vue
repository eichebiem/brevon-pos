<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit, update } from '@/routes/admin/settings';

const props = defineProps<{
    settings: {
        name: string;
        logo_url: string | null;
        receipt_footer: string | null;
        discount_approval_over: string;
        refund_approval_over: string;
        currency: string;
        timezone: string;
    };
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Store settings', href: edit() }] },
});

const form = useForm<{
    name: string;
    receipt_footer: string;
    logo: File | null;
    remove_logo: boolean;
    discount_approval_over: string;
    refund_approval_over: string;
}>({
    name: props.settings.name,
    receipt_footer: props.settings.receipt_footer ?? '',
    discount_approval_over: props.settings.discount_approval_over,
    refund_approval_over: props.settings.refund_approval_over,
    logo: null,
    remove_logo: false,
});

const preview = ref<string | null>(null);
const shownLogo = computed(() =>
    form.remove_logo ? null : (preview.value ?? props.settings.logo_url),
);

function pickLogo(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    form.logo = file;
    form.remove_logo = false;
    preview.value = file ? URL.createObjectURL(file) : null;
}

function submit(): void {
    form.transform((data) => ({ ...data, _method: 'put' })).post(update().url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.logo = null;
            preview.value = null;
        },
    });
}
</script>

<template>
    <Head title="Store settings" />

    <form
        class="flex flex-1 flex-col gap-6 p-4 md:p-6"
        @submit.prevent="submit"
    >
        <header class="border-b border-border pb-4">
            <p class="eyebrow">Administration</p>
            <h1
                class="font-display text-3xl text-brevon-navy md:text-4xl dark:text-brevon-cream"
            >
                Store settings
            </h1>
            <p class="text-sm text-muted-foreground">
                Shown on receipts and screens. Each location's own address is
                set under Locations.
            </p>
        </header>

        <section
            class="grid max-w-2xl gap-5 rounded-xl border border-border bg-card p-5 shadow-(--shadow-card)"
        >
            <div class="grid gap-2">
                <Label for="name">Business name</Label>
                <Input id="name" v-model="form.name" required maxlength="150" />
                <InputError :message="form.errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="logo">Logo</Label>
                <div class="flex flex-wrap items-center gap-4">
                    <img
                        v-if="shownLogo"
                        :src="shownLogo"
                        alt="Current logo"
                        class="size-20 rounded-full object-cover ring-1 ring-brevon-gold/60"
                    />
                    <span
                        v-else
                        class="grid size-20 place-items-center rounded-full bg-secondary text-xs text-secondary-foreground"
                        >Default</span
                    >
                    <div class="grid gap-2">
                        <input
                            id="logo"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            class="text-sm file:mr-3 file:rounded-md file:border file:border-input file:bg-card file:px-3 file:py-1.5"
                            aria-describedby="logo-help"
                            @change="pickLogo"
                        />
                        <p id="logo-help" class="text-xs text-muted-foreground">
                            PNG, JPG or WebP, up to 1 MB. Square images look
                            best.
                        </p>
                        <label
                            v-if="settings.logo_url"
                            class="flex items-center gap-2 text-sm"
                        >
                            <input
                                v-model="form.remove_logo"
                                type="checkbox"
                                class="size-4 accent-brevon-navy"
                            />
                            Use the default logo instead
                        </label>
                    </div>
                </div>
                <InputError :message="form.errors.logo" />
            </div>

            <div class="grid gap-2">
                <Label for="footer">Receipt footer</Label>
                <textarea
                    id="footer"
                    v-model="form.receipt_footer"
                    rows="3"
                    maxlength="500"
                    class="rounded-md border border-input bg-card px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-ring"
                />
                <p class="text-xs text-muted-foreground">
                    Receipts always also state that they are not an official
                    receipt or invoice.
                </p>
                <InputError :message="form.errors.receipt_footer" />
            </div>

            <fieldset class="grid gap-4 border-t border-border pt-4">
                <legend class="pt-4 text-sm font-semibold">Discounts</legend>
                <div class="grid gap-2 sm:max-w-xs">
                    <Label for="discount_approval_over"
                        >Approve discounts over (₱)</Label
                    >
                    <Input
                        id="discount_approval_over"
                        v-model="form.discount_approval_over"
                        inputmode="decimal"
                        autocomplete="off"
                        aria-describedby="discount-approval-help"
                    />
                    <p
                        id="discount-approval-help"
                        class="text-xs text-muted-foreground"
                    >
                        A discount larger than this needs a manager to approve
                        it at the counter.
                    </p>
                    <InputError :message="form.errors.discount_approval_over" />
                </div>
            </fieldset>

            <fieldset class="grid gap-4 border-t border-border pt-4">
                <legend class="pt-4 text-sm font-semibold">Refunds</legend>
                <div class="grid gap-2 sm:max-w-xs">
                    <Label for="refund_approval_over"
                        >Refunds without approval up to (₱)</Label
                    >
                    <Input
                        id="refund_approval_over"
                        v-model="form.refund_approval_over"
                        inputmode="decimal"
                        autocomplete="off"
                        aria-describedby="refund-approval-help"
                    />
                    <p
                        id="refund-approval-help"
                        class="text-xs text-muted-foreground"
                    >
                        A refund larger than this needs a manager to approve it
                        at the counter. 99.99 (the default) means refunds of
                        ₱100.00 and up need a manager; 0.00 means every refund
                        does.
                    </p>
                    <InputError :message="form.errors.refund_approval_over" />
                </div>
            </fieldset>

            <dl
                class="grid gap-3 border-t border-border pt-4 text-sm sm:grid-cols-2"
            >
                <div>
                    <dt class="font-medium">Currency</dt>
                    <dd class="text-muted-foreground">
                        {{ settings.currency }} (Philippine peso)
                    </dd>
                </div>
                <div>
                    <dt class="font-medium">Time zone</dt>
                    <dd class="text-muted-foreground">
                        {{ settings.timezone }}
                    </dd>
                </div>
                <p class="text-xs text-muted-foreground sm:col-span-2">
                    Currency and time zone are fixed for this version because
                    every amount and business date depends on them.
                </p>
            </dl>

            <div>
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" /> Save settings
                </Button>
            </div>
        </section>
    </form>
</template>
