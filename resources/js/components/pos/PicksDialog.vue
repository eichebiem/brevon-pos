<script setup lang="ts">
import { Minus, Plus } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatMoney } from '@/lib/format';
import type { CartPick, PosProduct } from '@/types/pos';

/**
 * D-196: the cashier picks the doughnuts that go into a box or combo. The
 * Add button only works once exactly `pick_count` are picked. Stock shown
 * is what is left after the doughnuts already in this sale; the server
 * checks stock again at checkout.
 */
const open = defineModel<boolean>('open', { required: true });
const props = defineProps<{
    product: PosProduct | null;
    doughnuts: PosProduct[];
    /** Doughnuts already taken by other lines of this sale, by product id. */
    used: Map<number, number>;
}>();
const emit = defineEmits<{ add: [picks: CartPick[]] }>();

const counts = ref<Record<number, number>>({});

watch(
    () => [open.value, props.product] as const,
    ([isOpen]) => {
        if (isOpen) {
            counts.value = {};
        }
    },
);

const needed = computed(() => props.product?.pick_count ?? 0);
const picked = computed(() =>
    Object.values(counts.value).reduce((n, c) => n + c, 0),
);

function left(d: PosProduct): number | null {
    if (d.on_hand === null) {
        return null;
    }

    return Math.max(
        0,
        Math.floor(Number(d.on_hand)) -
            (props.used.get(d.id) ?? 0) -
            (counts.value[d.id] ?? 0),
    );
}

function change(d: PosProduct, by: number): void {
    const next = Math.max(0, (counts.value[d.id] ?? 0) + by);
    if (by > 0 && (picked.value >= needed.value || left(d) === 0)) {
        return;
    }
    counts.value = { ...counts.value, [d.id]: next };
}

function add(): void {
    if (picked.value !== needed.value) {
        return;
    }
    emit(
        'add',
        Object.entries(counts.value)
            .filter(([, q]) => q > 0)
            .map(([id, q]) => ({ product_id: Number(id), quantity: q })),
    );
    open.value = false;
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            v-if="product"
            class="max-h-[90svh] overflow-y-auto sm:max-w-2xl"
            data-test="pos-picks-dialog"
        >
            <DialogHeader>
                <DialogTitle class="font-display text-2xl">{{
                    product.name
                }}</DialogTitle>
                <DialogDescription>
                    Pick {{ needed }} doughnut{{ needed === 1 ? '' : 's' }} ·
                    {{ formatMoney(product.price) }}
                </DialogDescription>
            </DialogHeader>

            <div class="grid gap-1.5">
                <p
                    class="flex items-baseline justify-between text-sm font-semibold"
                    aria-live="polite"
                    data-test="pos-picks-count"
                >
                    {{ picked }} of {{ needed }} picked
                </p>
                <span
                    class="h-1.5 overflow-hidden rounded-full bg-muted"
                    aria-hidden="true"
                    ><span
                        :class="[
                            'block h-full rounded-full transition-[width] duration-200',
                            picked >= needed
                                ? 'bg-emerald-600'
                                : 'bg-brevon-gold',
                        ]"
                        :style="{
                            width: `${needed ? Math.min(100, (picked / needed) * 100) : 0}%`,
                        }"
                /></span>
            </div>

            <p
                v-if="doughnuts.length === 0"
                class="text-sm text-muted-foreground"
            >
                No doughnuts are on sale here right now.
            </p>
            <ul v-else class="grid gap-2 sm:grid-cols-2">
                <li
                    v-for="d in doughnuts"
                    :key="d.id"
                    :class="[
                        'flex min-h-14 items-center gap-2 rounded-lg border px-3 py-2',
                        (counts[d.id] ?? 0) > 0
                            ? 'border-brevon-navy bg-brevon-cream dark:bg-brevon-navy-dark'
                            : 'border-border',
                    ]"
                >
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium">{{ d.name }}</p>
                        <p
                            v-if="left(d) !== null"
                            class="text-xs text-muted-foreground"
                        >
                            {{ left(d) }} left
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-10"
                        :aria-label="`One less ${d.name}`"
                        :disabled="(counts[d.id] ?? 0) === 0"
                        @click="change(d, -1)"
                        ><Minus
                    /></Button>
                    <span class="w-6 text-center font-semibold tabular-nums">{{
                        counts[d.id] ?? 0
                    }}</span>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="size-10"
                        :aria-label="`One more ${d.name}`"
                        :disabled="picked >= needed || left(d) === 0"
                        :data-test="`pos-pick-${d.id}`"
                        @click="change(d, 1)"
                        ><Plus
                    /></Button>
                </li>
            </ul>

            <DialogFooter>
                <Button
                    type="button"
                    size="lg"
                    class="min-h-12 w-full sm:w-auto"
                    :disabled="picked !== needed"
                    data-test="pos-picks-add"
                    @click="add"
                    >Add to order</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
