<script setup lang="ts">
import { CheckCircle2, Printer } from '@lucide/vue';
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
import { receipt } from '@/routes/pos/orders';
import type { LastOrder } from '@/types/pos';

const open = defineModel<boolean>('open', { required: true });
const props = defineProps<{ order: LastOrder | null }>();

function printReceipt(): void {
    if (props.order) {
        // Opened from a click, so pop-up blockers allow it. Printing never affects the sale.
        window.open(
            receipt(props.order.id, { query: { auto: 1 } }).url,
            '_blank',
            'noopener',
        );
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            v-if="order"
            class="sm:max-w-md"
            data-test="pos-sale-complete"
        >
            <DialogHeader class="items-center text-center">
                <span
                    class="mb-1 grid size-16 animate-fade place-items-center rounded-full bg-emerald-50 ring-8 ring-emerald-50/60 dark:bg-emerald-950/40 dark:ring-emerald-950/20"
                    aria-hidden="true"
                    ><CheckCircle2
                        class="size-9 text-emerald-600 dark:text-emerald-400"
                /></span>
                <DialogTitle class="font-display text-2xl"
                    >Sale complete</DialogTitle
                >
                <DialogDescription>
                    Order
                    <strong class="font-mono text-foreground">{{
                        order.order_number
                    }}</strong>
                    · {{ formatMoney(order.grand_total) }} by
                    {{ order.payment_method }}
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="order.amount_tendered !== null"
                class="relative overflow-hidden rounded-xl bg-brevon-navy px-4 py-6 text-center text-brevon-cream dark:bg-brevon-navy-dark"
            >
                <span
                    class="absolute inset-x-0 top-0 h-1 bg-brevon-gold"
                    aria-hidden="true"
                />
                <span
                    class="block text-xs font-medium tracking-[0.14em] text-brevon-gold-light uppercase"
                    >Give change</span
                >
                <strong
                    class="mt-1 block font-display text-5xl text-white tabular-nums"
                    data-test="pos-complete-change"
                    >{{ formatMoney(order.change_amount) }}</strong
                >
                <span class="mt-1 block text-xs opacity-80"
                    >Received {{ formatMoney(order.amount_tendered) }}</span
                >
            </p>

            <DialogFooter class="grid grid-cols-2 gap-2 sm:justify-center">
                <Button
                    variant="outline"
                    size="lg"
                    class="min-h-12"
                    @click="printReceipt"
                    ><Printer aria-hidden="true" /> Print receipt</Button
                >
                <Button v-focus size="lg" class="min-h-12" @click="open = false"
                    >New sale</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
