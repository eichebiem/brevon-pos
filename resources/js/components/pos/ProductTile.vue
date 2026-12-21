<script setup lang="ts">
import { computed } from 'vue';
import { formatMoney, formatQuantity } from '@/lib/format';
import type { PosProduct } from '@/types/pos';

const props = defineProps<{
    product: PosProduct;
    inCart: number;
    category?: string;
}>();
defineEmits<{ pick: [product: PosProduct] }>();

// Stock shown for doughnuts sold from finished stock (display only; checkout re-checks).
const onHand = computed(() => props.product.on_hand);
const soldOut = computed(
    () => onHand.value !== null && Number(onHand.value) <= 0,
);
const lowStock = computed(
    () => onHand.value !== null && !soldOut.value && Number(onHand.value) <= 5,
);
const initials = computed(() =>
    props.product.name
        .split(/\s+/)
        .slice(0, 2)
        .map((w) => w[0])
        .join('')
        .toUpperCase(),
);
</script>

<template>
    <button
        type="button"
        :class="[
            'group relative flex min-h-40 cursor-pointer flex-col overflow-hidden rounded-lg border bg-card text-left shadow-(--shadow-card) transition-[border-color,box-shadow] duration-150 hover:border-brevon-navy/40 hover:shadow-(--shadow-raised) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-55 disabled:hover:border-border disabled:hover:shadow-(--shadow-card) dark:hover:border-brevon-gold-light/50',
            inCart > 0
                ? 'border-brevon-navy ring-1 ring-brevon-navy dark:border-brevon-gold-light dark:ring-brevon-gold-light'
                : 'border-border',
        ]"
        :disabled="soldOut"
        :aria-label="`${product.name}, ${product.prices_vary ? 'from ' : ''}${formatMoney(product.price)}${soldOut ? ', sold out' : ''}`"
        :data-test="`pos-product-${product.sku}`"
        @click="$emit('pick', product)"
    >
        <div
            class="relative flex h-24 items-center justify-center border-b border-border bg-brevon-cream dark:bg-brevon-navy-dark"
        >
            <img
                v-if="product.image_url"
                :src="product.image_url"
                alt=""
                loading="lazy"
                class="h-full w-full object-cover"
            />
            <span
                v-else
                class="grid size-14 place-items-center rounded-full border border-brevon-gold/60 bg-card font-display text-xl text-brevon-navy transition-colors group-hover:border-brevon-gold dark:bg-brevon-navy dark:text-brevon-cream"
                aria-hidden="true"
                >{{ initials }}</span
            >
            <span
                v-if="inCart > 0"
                class="absolute top-2 right-2 grid h-6 min-w-6 place-items-center rounded-full bg-brevon-navy px-1.5 text-xs font-semibold text-white dark:bg-brevon-gold-light dark:text-brevon-navy-dark"
                aria-hidden="true"
                >{{ inCart }}</span
            >
            <span
                v-if="product.pick_count"
                class="absolute top-2 left-2 rounded bg-brevon-navy px-1.5 py-0.5 text-[0.62rem] font-semibold tracking-wide text-white uppercase"
                aria-hidden="true"
                >Pick {{ product.pick_count }}</span
            >
        </div>
        <div class="flex flex-1 flex-col gap-1.5 p-3">
            <span class="line-clamp-2 text-sm leading-snug font-medium">{{
                product.name
            }}</span>
            <span class="mt-auto flex items-end justify-between gap-2">
                <span
                    class="text-[0.95rem] font-semibold text-brevon-navy tabular-nums dark:text-brevon-gold-light"
                    ><span
                        v-if="product.prices_vary"
                        class="text-xs font-normal text-muted-foreground"
                        >from </span
                    >{{ formatMoney(product.price) }}</span
                >
                <span
                    v-if="soldOut"
                    class="shrink-0 rounded bg-red-100 px-1.5 py-0.5 text-[0.68rem] font-semibold whitespace-nowrap text-red-900 dark:bg-red-950/40 dark:text-red-300"
                    >Sold out</span
                >
                <span
                    v-else-if="onHand !== null"
                    :class="[
                        'shrink-0 rounded px-1.5 py-0.5 text-[0.68rem] font-semibold whitespace-nowrap',
                        lowStock
                            ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/40 dark:text-amber-300'
                            : 'bg-secondary text-secondary-foreground',
                    ]"
                    >{{ formatQuantity(onHand) }} left</span
                >
            </span>
        </div>
    </button>
</template>
