<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Banknote,
    PackageSearch,
    ReceiptText,
    Scale,
    TrendingUp,
} from '@lucide/vue';
import { computed } from 'vue';
import ReportFilterBar from '@/components/reports/ReportFilterBar.vue';
import { Button } from '@/components/ui/button';
import { formatDate, formatMoney } from '@/lib/format';
import { dashboard } from '@/routes';
import { stock } from '@/routes/admin/inventory';
import { sales } from '@/routes/admin/reports';
import type {
    LocationOption,
    ProductRow,
    ReportFilters,
    SalesFigures,
} from '@/types/reports';

const props = defineProps<{
    filters: ReportFilters;
    options: { locations: LocationOption[] };
    figures: SalesFigures;
    days: { start: string; net: string; orders: number }[];
    top_products: ProductRow[];
    low_stock: number;
    canSeeReports: boolean;
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});

const maxNet = computed(() =>
    Math.max(1, ...props.days.map((d) => Number(d.net))),
);
const page = usePage();
const firstName = computed(
    () => page.props.auth.user.name.split(/\s+/)[0] ?? '',
);
const greeting = computed(() => {
    const hour = Number(
        new Intl.DateTimeFormat('en-PH', {
            timeZone: 'Asia/Manila',
            hour: 'numeric',
            hourCycle: 'h23',
        }).format(new Date()),
    );
    return hour < 12
        ? 'Good morning'
        : hour < 18
          ? 'Good afternoon'
          : 'Good evening';
});
// Short day label for the chart axis, e.g. "20".
const dayNum = (iso: string) => iso.slice(8, 10);
const reportQuery = computed(() => ({
    from: props.filters.from,
    to: props.filters.to,
    location: props.filters.location,
}));
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-8">
        <header
            class="flex flex-wrap items-end justify-between gap-4 border-b border-border pb-5"
        >
            <div>
                <p class="eyebrow">{{ greeting }}, {{ firstName }}</p>
                <h1
                    class="mt-1 font-display text-4xl text-brevon-navy dark:text-brevon-cream"
                >
                    Dashboard
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ formatDate(filters.from) }}
                    <template v-if="filters.to !== filters.from">
                        – {{ formatDate(filters.to) }}</template
                    >
                    · sales that were paid and not cancelled.
                </p>
            </div>
            <Button v-if="canSeeReports" variant="outline" as-child>
                <Link :href="sales({ query: reportQuery })"
                    >Full sales report <ArrowUpRight aria-hidden="true"
                /></Link>
            </Button>
        </header>

        <ReportFilterBar
            :url="dashboard().url"
            :filters="filters"
            :locations="options.locations"
        />

        <dl
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-5"
            data-test="dashboard-kpis"
        >
            <div
                class="relative overflow-hidden rounded-xl bg-brevon-navy p-5 text-white shadow-(--shadow-raised) sm:col-span-2 lg:col-span-4 xl:col-span-1 dark:bg-brevon-navy-light"
            >
                <span
                    class="absolute inset-x-0 top-0 h-1 bg-brevon-gold"
                    aria-hidden="true"
                />
                <div class="flex items-center justify-between">
                    <dt class="text-sm text-brevon-cream/80">Net sales</dt>
                    <Banknote
                        class="size-5 text-brevon-gold-light"
                        aria-hidden="true"
                    />
                </div>
                <dd
                    class="mt-3 font-display text-3xl text-brevon-gold-light tabular-nums"
                    data-test="kpi-net"
                >
                    {{ formatMoney(figures.net) }}
                </dd>
                <p class="mt-1 text-xs text-brevon-cream/70">
                    after {{ formatMoney(figures.discounts) }} discounts and
                    {{ formatMoney(figures.refunds) }} refunds
                </p>
            </div>
            <div
                class="rounded-xl border border-border bg-card p-5 shadow-(--shadow-card)"
            >
                <div class="flex items-center justify-between">
                    <dt class="text-sm text-muted-foreground">Gross sales</dt>
                    <TrendingUp
                        class="size-5 text-brevon-navy/60 dark:text-brevon-gold-light"
                        aria-hidden="true"
                    />
                </div>
                <dd
                    class="mt-3 text-2xl font-semibold text-brevon-navy tabular-nums dark:text-brevon-cream"
                >
                    {{ formatMoney(figures.gross) }}
                </dd>
            </div>
            <div
                class="rounded-xl border border-border bg-card p-5 shadow-(--shadow-card)"
            >
                <div class="flex items-center justify-between">
                    <dt class="text-sm text-muted-foreground">Orders</dt>
                    <ReceiptText
                        class="size-5 text-brevon-navy/60 dark:text-brevon-gold-light"
                        aria-hidden="true"
                    />
                </div>
                <dd
                    class="mt-3 text-2xl font-semibold text-brevon-navy tabular-nums dark:text-brevon-cream"
                >
                    {{ figures.orders }}
                </dd>
            </div>
            <div
                class="rounded-xl border border-border bg-card p-5 shadow-(--shadow-card)"
            >
                <div class="flex items-center justify-between">
                    <dt class="text-sm text-muted-foreground">Average order</dt>
                    <Scale
                        class="size-5 text-brevon-navy/60 dark:text-brevon-gold-light"
                        aria-hidden="true"
                    />
                </div>
                <dd
                    class="mt-3 text-2xl font-semibold text-brevon-navy tabular-nums dark:text-brevon-cream"
                >
                    {{ formatMoney(figures.average) }}
                </dd>
                <p class="mt-1 text-xs text-muted-foreground">
                    net sales ÷ orders
                </p>
            </div>
            <div
                :class="[
                    'rounded-xl border bg-card p-5 shadow-(--shadow-card)',
                    low_stock > 0
                        ? 'border-red-200 dark:border-red-900/60'
                        : 'border-border',
                ]"
            >
                <div class="flex items-center justify-between">
                    <dt class="text-sm text-muted-foreground">Low stock</dt>
                    <PackageSearch
                        :class="[
                            'size-5',
                            low_stock > 0
                                ? 'text-red-700 dark:text-red-400'
                                : 'text-brevon-navy/60 dark:text-brevon-gold-light',
                        ]"
                        aria-hidden="true"
                    />
                </div>
                <dd
                    class="mt-3 text-2xl font-semibold tabular-nums"
                    :class="
                        low_stock > 0
                            ? 'text-red-700 dark:text-red-400'
                            : 'text-brevon-navy dark:text-brevon-cream'
                    "
                >
                    {{ low_stock }}
                </dd>
                <Link
                    :href="stock({ query: { low: 1 } })"
                    class="mt-1 inline-block text-xs text-muted-foreground underline underline-offset-4 hover:text-foreground"
                    >items at or below reorder level now</Link
                >
            </div>
        </dl>

        <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
            <section
                class="rounded-xl border border-border bg-card p-5 shadow-(--shadow-card) md:p-6"
                aria-labelledby="daily-heading"
            >
                <div class="mb-5 flex items-baseline justify-between gap-3">
                    <h2
                        id="daily-heading"
                        class="font-display text-xl text-brevon-navy dark:text-brevon-cream"
                    >
                        Net sales by day
                    </h2>
                    <span class="eyebrow"
                        >{{ days.length }} day{{
                            days.length === 1 ? '' : 's'
                        }}</span
                    >
                </div>
                <p v-if="!days.length" class="text-sm text-muted-foreground">
                    No sales in these dates.
                </p>
                <template v-else>
                    <ol
                        class="relative flex h-56 items-end gap-1.5 border-b border-border bg-[linear-gradient(to_top,var(--border)_1px,transparent_1px)] bg-[length:100%_25%]"
                        data-test="dashboard-days"
                    >
                        <li
                            v-for="d in days"
                            :key="d.start"
                            class="group relative flex h-full min-w-0 flex-1 flex-col items-center justify-end"
                        >
                            <span
                                class="pointer-events-none absolute z-10 hidden -translate-y-2 rounded-md bg-brevon-navy-dark px-2 py-1 text-xs whitespace-nowrap text-white shadow-(--shadow-raised) group-hover:block"
                                :style="{
                                    bottom: `${Math.max(2, (Number(d.net) / maxNet) * 92)}%`,
                                }"
                                aria-hidden="true"
                                >{{ formatMoney(d.net) }} ·
                                {{ d.orders }} orders</span
                            >
                            <span
                                class="w-full max-w-12 rounded-t-sm bg-brevon-navy transition-colors group-hover:bg-brevon-gold dark:bg-brevon-gold-light"
                                :style="{
                                    height: `${Math.max(2, (Number(d.net) / maxNet) * 92)}%`,
                                }"
                                aria-hidden="true"
                            />
                            <span class="sr-only"
                                >{{ formatDate(d.start) }}:
                                {{ formatMoney(d.net) }} from
                                {{ d.orders }} orders</span
                            >
                        </li>
                    </ol>
                    <ol class="mt-2 flex gap-1.5" aria-hidden="true">
                        <li
                            v-for="d in days"
                            :key="d.start"
                            class="min-w-0 flex-1 truncate text-center text-xs text-muted-foreground"
                        >
                            {{
                                days.length > 10
                                    ? dayNum(d.start)
                                    : formatDate(d.start)
                            }}
                        </li>
                    </ol>
                </template>
            </section>

            <section
                class="rounded-xl border border-border bg-card p-5 shadow-(--shadow-card) md:p-6"
                aria-labelledby="top-heading"
            >
                <h2
                    id="top-heading"
                    class="mb-4 font-display text-xl text-brevon-navy dark:text-brevon-cream"
                >
                    Best sellers
                </h2>
                <p
                    v-if="!top_products.length"
                    class="text-sm text-muted-foreground"
                >
                    No sales in these dates.
                </p>
                <ol v-else class="divide-y divide-border text-sm">
                    <li
                        v-for="(p, i) in top_products"
                        :key="i"
                        class="flex items-center gap-3 py-2.5"
                    >
                        <span
                            :class="[
                                'grid size-7 shrink-0 place-items-center rounded-full text-xs font-semibold',
                                i === 0
                                    ? 'bg-brevon-gold text-brevon-navy-dark'
                                    : 'bg-muted text-muted-foreground',
                            ]"
                            aria-hidden="true"
                            >{{ i + 1 }}</span
                        >
                        <span class="min-w-0 flex-1"
                            ><span class="font-medium"
                                >{{ p.name
                                }}<template v-if="p.variant">
                                    ({{ p.variant }})</template
                                ></span
                            >
                            <span class="block text-xs text-muted-foreground"
                                >{{ p.quantity }} sold</span
                            ></span
                        >
                        <span class="font-semibold tabular-nums">{{
                            formatMoney(p.net)
                        }}</span>
                    </li>
                </ol>
            </section>
        </div>
    </div>
</template>
