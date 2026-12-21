<script setup lang="ts">
import { uuid } from '@/lib/uuid';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    BadgePercent,
    Banknote,
    Coffee,
    CupSoda,
    Donut,
    Gift,
    LayoutGrid,
    Leaf,
    Package,
    Sparkles,
    Minus,
    Plus,
    Search,
    ShoppingBag,
    Smartphone,
    Timer,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { Component } from 'vue';
import { toast } from 'vue-sonner';
import ApproveDiscountDialog from '@/components/pos/ApproveDiscountDialog.vue';
import DiscountDialog from '@/components/pos/DiscountDialog.vue';
import ItemDialog from '@/components/pos/ItemDialog.vue';
import PaymentDialog from '@/components/pos/PaymentDialog.vue';
import PicksDialog from '@/components/pos/PicksDialog.vue';
import ProductTile from '@/components/pos/ProductTile.vue';
import SaleCompleteDialog from '@/components/pos/SaleCompleteDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatMoney, selectClass } from '@/lib/format';
import { postJson, ValidationFailed } from '@/lib/http';
import { checkout, quote as quoteRoute } from '@/routes/pos';
import { shift as shiftPage } from '@/routes/staff';
import type {
    CartLine,
    CartPick,
    ChosenDiscount,
    LastOrder,
    PosDiscount,
    PosCatalog,
    PosOrderType,
    PosPaymentMethod,
    PosProduct,
    Quote,
} from '@/types/pos';

const props = defineProps<{
    canOpenShift: boolean;
    canSell: boolean;
    canApproveDiscount: boolean;
    discounts: PosDiscount[];
    catalog: PosCatalog | null;
    paymentMethods: PosPaymentMethod[];
    orderTypes: PosOrderType[];
}>();

const page = usePage();
const activeShift = computed(() => page.props.activeShift);

// ---- Catalog browsing (FR-024) -------------------------------------------
const tab = ref<number | 'all'>('all');
const search = ref('');
const searchInput = ref<InstanceType<typeof Input> | null>(null);

const products = computed(() => props.catalog?.products ?? []);
const visible = computed(() => {
    const term = search.value.trim().toLowerCase();

    return products.value.filter((p) =>
        term !== ''
            ? `${p.name} ${p.sku}`.toLowerCase().includes(term)
            : tab.value === 'all' || p.tab_id === tab.value,
    );
});
// Headings: one per category on All and in search results (D-177), and
// sub-category headings within a tab when a category has any.
const tabNames = computed(
    () => new Map((props.catalog?.categories ?? []).map((c) => [c.id, c.name])),
);
const sections = computed(() => {
    const across = tab.value === 'all' || search.value.trim() !== '';
    const groups = new Map<string, PosProduct[]>();
    for (const p of visible.value) {
        const key = across
            ? [tabNames.value.get(p.tab_id), p.group]
                  .filter(Boolean)
                  .join(' · ')
            : (p.group ?? '');
        groups.set(key, [...(groups.get(key) ?? []), p]);
    }

    return [...groups.entries()].map(([name, items]) => ({ name, items }));
});
// Category rail icon by category name (decorative).
function categoryIcon(name: string): Component {
    const key = name.toLowerCase();
    if (key === 'all') return LayoutGrid;
    if (/matcha/.test(key)) return Leaf;
    if (/lemon/.test(key)) return CupSoda;
    if (/coffee/.test(key)) return Coffee;
    if (/box|assort/.test(key)) return Package;
    if (/combo/.test(key)) return Gift;
    if (/premium/.test(key)) return Sparkles;
    return Donut;
}

// Category pill counts (display only).
function countFor(id: number | 'all'): number {
    return id === 'all'
        ? products.value.length
        : products.value.filter((p) => p.tab_id === id).length;
}
const byId = computed(
    () => new Map(products.value.map((p) => [p.id, p] as const)),
);

// ---- Cart (FR-025): ids and choices only; prices come from the server ----
const storageKey = computed(() =>
    activeShift.value ? `brevon.pos.cart.${activeShift.value.number}` : null,
);
const cart = ref<CartLine[]>([]);
const orderType = ref(props.orderTypes[0]?.value ?? 'dine_in');
const orderNotes = ref('');

function restoreCart(): void {
    if (!storageKey.value) {
        return;
    }
    try {
        const saved = JSON.parse(
            sessionStorage.getItem(storageKey.value) ?? 'null',
        ) as { cart: CartLine[]; orderType: string; orderNotes: string } | null;
        if (saved) {
            // Drop lines whose product is no longer sold here.
            cart.value = saved.cart.filter((l) => byId.value.has(l.product_id));
            // A saved type the POS no longer offers (e.g. Walk-in, D-181) falls back to the first one.
            if (props.orderTypes.some((t) => t.value === saved.orderType)) {
                orderType.value = saved.orderType;
            }
            orderNotes.value = saved.orderNotes;
        }
    } catch {
        sessionStorage.removeItem(storageKey.value);
    }
}

watch(
    [cart, orderType, orderNotes],
    () => {
        if (storageKey.value) {
            sessionStorage.setItem(
                storageKey.value,
                JSON.stringify({
                    cart: cart.value,
                    orderType: orderType.value,
                    orderNotes: orderNotes.value,
                }),
            );
        }
    },
    { deep: true },
);

const inCart = computed(() => {
    const counts = new Map<number, number>();
    for (const l of cart.value) {
        counts.set(l.product_id, (counts.get(l.product_id) ?? 0) + l.quantity);
    }

    return counts;
});

const pickerOpen = ref(false);
const picking = ref<PosProduct | null>(null);

// D-196: boxes and combos open the doughnut picker; each one is its own line.
const picksOpen = ref(false);
const boxing = ref<PosProduct | null>(null);
const doughnuts = computed(() => products.value.filter((p) => p.pickable));
const usedDoughnuts = computed(() => {
    const used = new Map<number, number>();
    for (const l of cart.value) {
        if (byId.value.get(l.product_id)?.pickable) {
            used.set(l.product_id, (used.get(l.product_id) ?? 0) + l.quantity);
        }
        for (const p of l.picks ?? []) {
            used.set(p.product_id, (used.get(p.product_id) ?? 0) + p.quantity);
        }
    }

    return used;
});

function addBox(productId: number, picks: CartPick[]): void {
    cart.value.push({
        key: `${productId}:box:${uuid()}`,
        product_id: productId,
        variant_id: null,
        quantity: 1,
        notes: '',
        picks,
    });
}

function pickNames(line: CartLine): string {
    return (line.picks ?? [])
        .map(
            (p) =>
                `${p.quantity} ${byId.value.get(p.product_id)?.name ?? 'doughnut no longer sold here'}`,
        )
        .join(', ');
}

function pick(product: PosProduct): void {
    if (product.pick_count) {
        boxing.value = product;
        picksOpen.value = true;

        return;
    }
    if (product.variants.length > 0) {
        picking.value = product;
        pickerOpen.value = true;

        return;
    }
    addLine(product.id, {
        variant_id: null,
        quantity: 1,
        notes: '',
    });
}

function addLine(
    productId: number,
    choice: {
        variant_id: number | null;
        quantity: number;
        notes: string;
    },
): void {
    const key = `${productId}:${choice.variant_id ?? ''}:${choice.notes}`;
    const existing = cart.value.find((l) => l.key === key);
    if (existing) {
        existing.quantity = Math.min(999, existing.quantity + choice.quantity);

        return;
    }
    cart.value.push({
        key,
        product_id: productId,
        variant_id: choice.variant_id,
        quantity: choice.quantity,
        notes: choice.notes,
    });
}

function changeQuantity(line: CartLine, by: number): void {
    if (line.picks?.length) {
        return; // one box or combo a line (D-196)
    }
    line.quantity = Math.max(1, Math.min(999, line.quantity + by));
}

function removeLine(index: number): void {
    cart.value.splice(index, 1);
}

function clearSale(): void {
    cart.value = [];
    discount.value = null;
    approver.value = null;
    discountErrors.value = {};
    orderNotes.value = '';
    orderType.value = props.orderTypes[0]?.value ?? 'dine_in';
    lineErrors.value = {};
    banner.value = null;
}

// ---- Discount (D-146): one per order; a manager approves big ones ---------
const discount = ref<ChosenDiscount | null>(null);
const approver = ref<{ username: string; password: string } | null>(null);
const discountOpen = ref(false);
const approveOpen = ref(false);
const discountErrors = ref<Record<string, string | undefined>>({});

function discountPayload(withDetails: boolean) {
    if (!discount.value) {
        return null;
    }
    const keys = discount.value.lineKeys;
    const lines =
        keys === null
            ? null
            : cart.value
                  .map((l, i) => (keys.includes(l.key) ? i : -1))
                  .filter((i) => i >= 0);
    if (!withDetails) {
        return { id: discount.value.id, lines };
    }

    return {
        id: discount.value.id,
        lines,
        reason: discount.value.reason || null,
        beneficiary: discount.value.beneficiary,
        approver: approver.value,
    };
}

function applyDiscount(choice: ChosenDiscount): void {
    discount.value = choice;
    approver.value = null;
    discountErrors.value = {};
    void refreshQuote();
}

function removeDiscount(): void {
    discount.value = null;
    approver.value = null;
    discountErrors.value = {};
    void refreshQuote();
}

const needsApproval = computed(
    () =>
        !!quote.value?.discount_needs_approval &&
        !props.canApproveDiscount &&
        approver.value === null,
);

// ---- Server quote (FR-026): totals are never calculated here (D-034) ------
const quote = ref<Quote | null>(null);
const quoting = ref(false);
const lineErrors = ref<Record<number, string>>({});
const banner = ref<string | null>(null);
let quoteTimer: ReturnType<typeof setTimeout> | undefined;
let quoteAbort: AbortController | null = null;

function itemsPayload() {
    return cart.value.map((l) => ({
        product_id: l.product_id,
        variant_id: l.variant_id,
        quantity: l.quantity,
        notes: l.notes || null,
        picks: l.picks?.length ? l.picks : null,
    }));
}

function applyErrors(errors: Record<string, string | string[]>): void {
    const lines: Record<number, string> = {};
    let general: string | null = null;
    for (const [key, value] of Object.entries(errors)) {
        const message = Array.isArray(value) ? value[0] : value;
        const match = key.match(/^items\.(\d+)/);
        if (match) {
            lines[Number(match[1])] = message;
        } else if (
            key === 'items' ||
            key === 'shift' ||
            key === 'expected_total'
        ) {
            general = message;
        } else if (key.startsWith('discount')) {
            discountErrors.value[key] = message;
        }
    }
    lineErrors.value = lines;
    banner.value = general;
}

async function refreshQuote(tendered: string | null = null): Promise<void> {
    quoteAbort?.abort();
    if (cart.value.length === 0) {
        quote.value = null;
        lineErrors.value = {};
        banner.value = null;

        return;
    }
    quoteAbort = new AbortController();
    quoting.value = true;
    try {
        quote.value = await postJson<Quote>(
            quoteRoute().url,
            {
                items: itemsPayload(),
                discount: discountPayload(false),
                payment:
                    tendered !== null && tendered !== ''
                        ? { amount_tendered: tendered }
                        : null,
            },
            quoteAbort.signal,
        );
        lineErrors.value = {};
        banner.value = null;
        discountErrors.value = {};
    } catch (error) {
        if (error instanceof ValidationFailed) {
            quote.value = null;
            discountErrors.value = {};
            applyErrors(error.errors);
        } else if (!(error instanceof DOMException)) {
            banner.value =
                'Could not get the total. Check the connection and try again.';
        }
    } finally {
        quoting.value = false;
    }
}

watch(
    cart,
    () => {
        clearTimeout(quoteTimer);
        quoteTimer = setTimeout(() => void refreshQuote(), 200);
    },
    { deep: true },
);

const total = computed(() => quote.value?.grand_total ?? null);
const itemCount = computed(() =>
    cart.value.reduce((n, l) => n + l.quantity, 0),
);

// ---- Payment and checkout (FR-031–FR-038) -------------------------------
const payOpen = ref(false);
const payMethod = ref<PosPaymentMethod | null>(null);
const tendered = ref('');
const change = ref<string | null>(null);
const processing = ref(false);
const paymentErrors = ref<Record<string, string | undefined>>({});

// One key per distinct sale attempt: a retry of the same request reuses it
// (the server returns the same order), any change gets a fresh key (D-105).
let idempotencyKey = uuid();
let lastAttempt = '';

let changeTimer: ReturnType<typeof setTimeout> | undefined;
watch(tendered, (value) => {
    change.value = null;
    clearTimeout(changeTimer);
    if (value.trim() !== '' && /^\d+(\.\d{1,2})?$/.test(value.trim())) {
        changeTimer = setTimeout(async () => {
            await refreshQuote(value.trim());
            change.value = quote.value?.change ?? null;
        }, 200);
    }
});

const canCheckout = computed(
    () =>
        props.canSell &&
        cart.value.length > 0 &&
        quote.value !== null &&
        !quoting.value &&
        Object.keys(lineErrors.value).length === 0 &&
        !needsApproval.value,
);

function openPayment(method: PosPaymentMethod): void {
    if (!canCheckout.value) {
        return;
    }
    payMethod.value = method;
    paymentErrors.value = {};
    change.value = null;
    payOpen.value = true;
}

const lastOrder = ref<LastOrder | null>(null);
const completeOpen = ref(false);

function submit(payment: { reference: string }): void {
    if (!payMethod.value || processing.value || !quote.value) {
        return;
    }
    const isCash = payMethod.value.type === 'cash';
    const body = {
        order_type: orderType.value,
        notes: orderNotes.value.trim() || null,
        items: itemsPayload(),
        discount: discountPayload(true),
        expected_total: quote.value.grand_total,
        payment: {
            method: payMethod.value.code,
            amount_tendered: isCash ? tendered.value.trim() : null,
            reference: isCash ? null : payment.reference,
        },
    };
    // The approver's password never goes into the retry fingerprint.
    const attempt = JSON.stringify({
        ...body,
        discount: body.discount
            ? { ...body.discount, approver: body.discount.approver?.username }
            : null,
    });
    if (attempt !== lastAttempt) {
        idempotencyKey = uuid();
        lastAttempt = attempt;
    }

    processing.value = true;
    router.post(
        checkout().url,
        { ...body, idempotency_key: idempotencyKey },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                payOpen.value = false;
                clearSale();
                lastAttempt = '';
            },
            onError: (errors) => {
                paymentErrors.value = errors;
                discountErrors.value = {};
                applyErrors(errors);
                if (errors['discount.approver']) {
                    approver.value = null;
                    payOpen.value = false;
                    approveOpen.value = true;

                    return;
                }
                if (Object.keys(errors).some((k) => k.startsWith('discount'))) {
                    payOpen.value = false;
                    discountOpen.value = true;

                    return;
                }
                if (
                    Object.keys(errors).some((k) => !k.startsWith('payment.'))
                ) {
                    payOpen.value = false;
                    void refreshQuote();
                }
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}

// The server flashes the completed order (FR-033).
let stopFlash: (() => void) | undefined;
onMounted(() => {
    restoreCart();
    stopFlash = router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash as
            | { lastOrder?: LastOrder }
            | undefined;
        if (flash?.lastOrder) {
            lastOrder.value = flash.lastOrder;
            completeOpen.value = true;
        }
    });
    window.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    stopFlash?.();
    window.removeEventListener('keydown', onKey);
});

// ---- Keyboard shortcuts --------------------------------------------------
const cash = computed(() =>
    props.paymentMethods.find((m) => m.type === 'cash'),
);
const ewallet = computed(() =>
    props.paymentMethods.find((m) => m.type !== 'cash'),
);

function onKey(event: KeyboardEvent): void {
    const typing = (event.target as HTMLElement | null)?.closest(
        'input, textarea, select, [contenteditable]',
    );
    if (
        payOpen.value ||
        pickerOpen.value ||
        picksOpen.value ||
        completeOpen.value ||
        discountOpen.value ||
        approveOpen.value
    ) {
        return;
    }
    if (event.key === '/' && !typing) {
        event.preventDefault();
        (searchInput.value?.$el as HTMLInputElement | undefined)?.focus();
    } else if (event.key === 'F8' && cash.value) {
        event.preventDefault();
        openPayment(cash.value);
    } else if (event.key === 'F9' && ewallet.value) {
        event.preventDefault();
        openPayment(ewallet.value);
    }
}

function lineFor(index: number) {
    return quote.value?.lines[index] ?? null;
}

function lineLabel(line: CartLine) {
    const product = byId.value.get(line.product_id);
    const variant = product?.variants.find((v) => v.id === line.variant_id);

    return {
        name: product?.name ?? 'Item no longer sold here',
        detail: variant?.name ?? '',
    };
}

watch(
    () => props.catalog,
    () => {
        if (
            tab.value !== 'all' &&
            !props.catalog?.categories.some((c) => c.id === tab.value)
        ) {
            tab.value = 'all';
        }
    },
);
</script>

<template>
    <Head title="POS" />
    <!-- Screen readers: every page has one main heading (NFR-014). -->
    <h1 class="sr-only">Point of sale</h1>

    <!-- No shift: offer to open one (BR-017, D-103). -->
    <div
        v-if="!activeShift || !catalog"
        class="flex flex-1 flex-col items-center justify-center gap-6 p-6"
    >
        <section
            class="flex w-full max-w-lg animate-fade flex-col items-center gap-3 rounded-xl border border-t-4 border-border border-t-brevon-gold bg-card p-10 text-center shadow-(--shadow-raised)"
            aria-labelledby="no-shift-heading"
        >
            <span
                class="mb-2 grid size-14 place-items-center rounded-full bg-brevon-cream text-brevon-navy dark:bg-brevon-navy dark:text-brevon-gold-light"
                aria-hidden="true"
                ><Timer class="size-6"
            /></span>
            <h2
                id="no-shift-heading"
                class="font-display text-3xl text-brevon-navy dark:text-brevon-cream"
            >
                Open a shift to start selling
            </h2>
            <p class="max-w-sm text-sm text-muted-foreground">
                Choose your terminal and count the opening cash. Sales are
                recorded at the terminal's location.
            </p>
            <Button v-if="canOpenShift" size="lg" class="mt-3" as-child>
                <Link :href="shiftPage()"
                    ><Timer aria-hidden="true" /> Open shift</Link
                >
            </Button>
            <p v-else class="text-sm text-muted-foreground">
                Your role cannot open shifts. Ask a manager.
            </p>
        </section>
    </div>

    <div v-else class="flex min-h-0 flex-1 flex-col md:flex-row">
        <!-- Category rail -->
        <nav
            class="shrink-0 border-b border-border bg-card md:w-24 md:border-r md:border-b-0 lg:w-[7.5rem]"
            aria-label="Product categories"
        >
            <div
                class="flex [scrollbar-width:none] gap-1 overflow-x-auto p-2 md:h-full md:flex-col md:overflow-y-auto"
                role="tablist"
                aria-label="Categories"
            >
                <button
                    v-for="item in [
                        { id: 'all' as const, name: 'All' },
                        ...catalog.categories,
                    ]"
                    :key="item.id"
                    type="button"
                    role="tab"
                    :aria-selected="tab === item.id && search === ''"
                    :class="[
                        'relative flex min-h-11 shrink-0 cursor-pointer items-center gap-2 rounded-md px-3 text-left text-xs font-medium transition-colors md:min-h-20 md:flex-col md:justify-center md:gap-1.5 md:px-1.5 md:text-center',
                        tab === item.id && search === ''
                            ? 'bg-brevon-navy text-white shadow-(--shadow-card) md:after:absolute md:after:inset-y-3 md:after:right-0 md:after:w-[3px] md:after:rounded-l md:after:bg-brevon-gold dark:bg-brevon-navy-light'
                            : 'text-muted-foreground hover:bg-muted hover:text-foreground',
                    ]"
                    @click="
                        tab = item.id;
                        search = '';
                    "
                >
                    <component
                        :is="categoryIcon(item.name)"
                        :class="[
                            'size-5 shrink-0',
                            tab === item.id && search === ''
                                ? 'text-brevon-gold-light'
                                : '',
                        ]"
                        aria-hidden="true"
                    />
                    <span class="leading-tight">{{ item.name }}</span>
                    <span
                        class="text-[0.65rem] tabular-nums opacity-70"
                        aria-hidden="true"
                        >{{ countFor(item.id) }}</span
                    >
                </button>
            </div>
        </nav>

        <!-- Products -->
        <section
            class="flex min-h-0 min-w-0 flex-1 flex-col"
            aria-label="Products"
        >
            <div class="border-b border-border bg-card px-3 py-3 md:px-5">
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <kbd
                        class="pointer-events-none absolute top-1/2 right-3 hidden -translate-y-1/2 rounded border border-border bg-muted px-1.5 text-xs text-muted-foreground sm:block"
                        aria-hidden="true"
                        >/</kbd
                    >
                    <Input
                        ref="searchInput"
                        v-model="search"
                        type="search"
                        placeholder="Search products"
                        aria-label="Search products"
                        class="h-11 pl-10"
                        data-test="pos-search"
                        @keydown.escape="search = ''"
                    />
                </div>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto p-3 md:p-5">
                <p
                    v-if="visible.length === 0"
                    class="py-16 text-center text-sm text-muted-foreground"
                >
                    {{
                        products.length === 0
                            ? 'Nothing is available to sell here yet. Ask a manager to set products and prices for this location.'
                            : 'No products match your search.'
                    }}
                </p>
                <div
                    v-for="section in sections"
                    :key="section.name"
                    class="mb-7"
                >
                    <h3
                        v-if="section.name"
                        class="mb-3 flex items-baseline gap-3 border-b border-border pb-2"
                    >
                        <span
                            class="font-display text-xl text-brevon-navy dark:text-brevon-cream"
                            >{{ section.name }}</span
                        >
                        <span class="text-xs text-muted-foreground"
                            >{{ section.items.length }} items</span
                        >
                    </h3>
                    <div
                        class="grid grid-cols-[repeat(auto-fill,minmax(9.5rem,1fr))] gap-3"
                    >
                        <ProductTile
                            v-for="product in section.items"
                            :key="product.id"
                            :product="product"
                            :in-cart="inCart.get(product.id) ?? 0"
                            :category="tabNames.get(product.tab_id)"
                            @pick="pick"
                        />
                    </div>
                </div>
            </div>
        </section>

        <!-- Current order -->
        <aside
            class="flex max-h-[55svh] w-full shrink-0 flex-col border-t border-border bg-card md:max-h-none md:w-[18rem] md:border-t-0 md:border-l lg:w-[22rem] xl:w-[26rem]"
            aria-label="Current order"
        >
            <div
                class="flex items-center justify-between gap-2 border-b border-border px-5 py-3.5"
            >
                <div>
                    <p class="eyebrow">Order</p>
                    <h2
                        class="font-display text-2xl leading-tight text-brevon-navy dark:text-brevon-cream"
                    >
                        Current order
                        <span
                            v-if="itemCount"
                            class="ml-1 font-sans text-sm text-muted-foreground max-lg:hidden"
                            >· {{ itemCount }} item{{
                                itemCount === 1 ? '' : 's'
                            }}</span
                        >
                    </h2>
                </div>
                <Button
                    v-if="cart.length"
                    variant="ghost"
                    size="sm"
                    class="min-h-11 text-muted-foreground"
                    @click="clearSale"
                    ><X aria-hidden="true" /> Clear</Button
                >
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto">
                <div
                    v-if="cart.length === 0"
                    class="flex flex-col items-center gap-2 px-6 py-14 text-center"
                >
                    <ShoppingBag
                        class="size-8 text-muted-foreground/60"
                        aria-hidden="true"
                    />
                    <p class="text-sm text-muted-foreground">
                        Tap a product to add it.
                    </p>
                </div>
                <ul v-else class="divide-y divide-border" data-test="pos-cart">
                    <li
                        v-for="(line, index) in cart"
                        :key="line.key"
                        :class="[
                            'px-5 py-3',
                            lineErrors[index]
                                ? 'bg-red-50 dark:bg-red-950/30'
                                : '',
                        ]"
                    >
                        <div class="flex items-start gap-2">
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium">
                                    {{ lineLabel(line).name }}
                                </p>
                                <p
                                    v-if="lineLabel(line).detail"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ lineLabel(line).detail }}
                                </p>
                                <p
                                    v-if="line.picks?.length"
                                    class="text-xs text-muted-foreground"
                                    data-test="pos-cart-picks"
                                >
                                    {{ pickNames(line) }}
                                </p>
                                <p
                                    v-if="line.notes"
                                    class="text-xs text-muted-foreground italic"
                                >
                                    “{{ line.notes }}”
                                </p>
                            </div>
                            <span
                                class="text-sm font-semibold whitespace-nowrap tabular-nums"
                                >{{
                                    lineFor(index)
                                        ? formatMoney(
                                              lineFor(index)!.line_total,
                                          )
                                        : '…'
                                }}</span
                            >
                        </div>
                        <div class="mt-2 flex items-center gap-2">
                            <div
                                class="inline-flex items-center rounded-md border border-input"
                            >
                                <button
                                    type="button"
                                    class="grid size-10 cursor-pointer place-items-center rounded-l-md hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                                    :aria-label="`One less ${lineLabel(line).name}`"
                                    :disabled="
                                        line.quantity <= 1 ||
                                        !!line.picks?.length
                                    "
                                    @click="changeQuantity(line, -1)"
                                >
                                    <Minus class="size-4" />
                                </button>
                                <span
                                    class="w-9 border-x border-input text-center text-sm leading-10 font-semibold tabular-nums"
                                    aria-live="polite"
                                    >{{ line.quantity }}</span
                                >
                                <button
                                    type="button"
                                    class="grid size-10 cursor-pointer place-items-center rounded-r-md hover:bg-muted disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent"
                                    :aria-label="`One more ${lineLabel(line).name}`"
                                    :disabled="
                                        line.quantity >= 999 ||
                                        !!line.picks?.length
                                    "
                                    @click="changeQuantity(line, 1)"
                                >
                                    <Plus class="size-4" />
                                </button>
                            </div>
                            <span
                                v-if="lineFor(index)"
                                class="text-xs text-muted-foreground"
                                >×
                                {{
                                    formatMoney(lineFor(index)!.unit_price)
                                }}</span
                            >
                            <Button
                                variant="ghost"
                                size="icon"
                                class="ml-auto size-10 text-muted-foreground hover:text-red-700 dark:hover:text-red-400"
                                :aria-label="`Remove ${lineLabel(line).name}`"
                                @click="removeLine(index)"
                                ><Trash2
                            /></Button>
                        </div>
                        <p
                            v-if="lineErrors[index]"
                            class="mt-1 text-xs font-medium text-red-700 dark:text-red-400"
                            role="alert"
                        >
                            {{ lineErrors[index] }}
                        </p>
                    </li>
                </ul>
            </div>

            <div
                class="grid gap-3 border-t border-border bg-muted/50 p-4 md:p-5"
            >
                <div class="grid grid-cols-2 items-start gap-2">
                    <div class="grid gap-1">
                        <Label for="order-type" class="text-xs"
                            >Order type</Label
                        >
                        <select
                            id="order-type"
                            v-model="orderType"
                            :class="[selectClass, 'h-11']"
                        >
                            <option
                                v-for="type in orderTypes"
                                :key="type.value"
                                :value="type.value"
                            >
                                {{ type.label }}
                            </option>
                        </select>
                    </div>
                    <div class="grid gap-1">
                        <Label for="order-notes" class="text-xs"
                            >Order note</Label
                        >
                        <Input
                            id="order-notes"
                            v-model="orderNotes"
                            maxlength="500"
                            placeholder="Optional"
                            aria-describedby="order-notes-hint"
                            class="h-11"
                        />
                        <p
                            id="order-notes-hint"
                            class="text-xs text-muted-foreground"
                        >
                            No names or phone numbers.
                        </p>
                    </div>
                </div>

                <p
                    v-if="banner"
                    class="rounded-md bg-red-100 px-3 py-2 text-sm text-red-900 dark:bg-red-950/40 dark:text-red-300"
                    role="alert"
                    data-test="pos-banner"
                >
                    {{ banner }}
                </p>

                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        class="min-h-11"
                        :disabled="!canSell || cart.length === 0"
                        data-test="pos-discount"
                        @click="discountOpen = true"
                        ><BadgePercent aria-hidden="true" />
                        {{ discount ? 'Change discount' : 'Discount' }}</Button
                    >
                    <Button
                        v-if="needsApproval"
                        size="sm"
                        variant="secondary"
                        class="min-h-11"
                        data-test="pos-approve"
                        @click="approveOpen = true"
                        >Manager approval needed</Button
                    >
                    <span
                        v-else-if="approver"
                        class="text-xs text-muted-foreground"
                        >Approved by {{ approver.username }}</span
                    >
                </div>
                <p
                    v-if="discount && discountErrors.discount"
                    class="rounded-md bg-red-100 px-3 py-2 text-sm text-red-900 dark:bg-red-950/40 dark:text-red-300"
                    role="alert"
                >
                    {{ discountErrors.discount }}
                    <button
                        type="button"
                        class="ml-1 underline"
                        @click="removeDiscount"
                    >
                        Remove discount
                    </button>
                </p>

                <dl
                    v-if="quote && Number(quote.discount_total) > 0"
                    class="grid grid-cols-[1fr_auto] gap-x-2 gap-y-0.5 text-sm"
                    data-test="pos-breakdown"
                >
                    <dt class="text-muted-foreground">Subtotal</dt>
                    <dd class="text-right tabular-nums">
                        {{ formatMoney(quote.subtotal) }}
                    </dd>
                    <template v-if="quote.discount">
                        <dt class="text-muted-foreground">
                            {{ quote.discount.name }}
                        </dt>
                        <dd
                            class="text-right text-red-700 tabular-nums dark:text-red-400"
                            data-test="pos-discount-amount"
                        >
                            −{{ formatMoney(quote.discount.amount) }}
                        </dd>
                    </template>
                </dl>

                <dl
                    class="flex items-center justify-between rounded-lg bg-brevon-navy px-4 py-3 text-white dark:bg-brevon-navy-dark"
                >
                    <dt
                        class="text-xs font-medium tracking-[0.14em] text-brevon-cream/75 uppercase"
                    >
                        Total
                    </dt>
                    <dd
                        class="flex items-center gap-2 font-display text-3xl leading-none text-brevon-gold-light tabular-nums"
                        data-test="pos-total"
                    >
                        <Spinner v-if="quoting" class="size-4" />
                        {{ total ? formatMoney(total) : formatMoney('0') }}
                    </dd>
                </dl>

                <div class="grid grid-cols-2 gap-2">
                    <Button
                        v-for="method in paymentMethods"
                        :key="method.code"
                        size="lg"
                        :variant="
                            method.type === 'cash' ? 'secondary' : 'outline'
                        "
                        class="min-h-14 text-base font-semibold"
                        :disabled="!canCheckout"
                        :data-test="`pos-pay-${method.code}`"
                        @click="openPayment(method)"
                    >
                        <Banknote
                            v-if="method.type === 'cash'"
                            aria-hidden="true"
                        />
                        <Smartphone v-else aria-hidden="true" />
                        {{ method.name }}
                        <kbd
                            class="hidden rounded border border-current/30 px-1 text-[10px] opacity-70 lg:inline"
                            >{{ method.type === 'cash' ? 'F8' : 'F9' }}</kbd
                        >
                    </Button>
                </div>
                <p v-if="!canSell" class="text-xs text-muted-foreground">
                    Your role can view the POS but not take payments.
                </p>
            </div>
        </aside>
    </div>

    <PicksDialog
        v-model:open="picksOpen"
        :product="boxing"
        :doughnuts="doughnuts"
        :used="usedDoughnuts"
        @add="(picks) => boxing && addBox(boxing.id, picks)"
    />
    <ItemDialog
        v-model:open="pickerOpen"
        :product="picking"
        @add="(line) => picking && addLine(picking.id, line)"
    />
    <PaymentDialog
        v-model:open="payOpen"
        v-model:tendered="tendered"
        :method="payMethod"
        :total="total"
        :change="change"
        :processing="processing"
        :errors="paymentErrors"
        @confirm="submit"
    />
    <SaleCompleteDialog v-model:open="completeOpen" :order="lastOrder" />
    <DiscountDialog
        v-model:open="discountOpen"
        :discounts="discounts"
        :lines="
            cart.map((l) => ({
                key: l.key,
                label: `${l.quantity} × ${lineLabel(l).name}${lineLabel(l).detail ? ` (${lineLabel(l).detail})` : ''}`,
            }))
        "
        :current="discount"
        :errors="discountErrors"
        @apply="applyDiscount"
        @remove="removeDiscount"
    />
    <ApproveDiscountDialog
        v-model:open="approveOpen"
        :name="quote?.discount?.name ?? null"
        :amount="quote?.discount?.amount ?? null"
        :error="discountErrors['discount.approver']"
        @approve="(a) => (approver = a)"
    />
</template>
