<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import ReceiptView from '@/components/pos/ReceiptView.vue';
import type { Receipt } from '@/types/pos';

const props = defineProps<{ receipt: Receipt; autoPrint: boolean }>();

// Opened right after a sale with ?auto=1: print straight away. A print
// failure or a cancelled dialog never affects the sale (invariant 14).
function print(): void {
    window.print();
}

onMounted(() => {
    if (props.autoPrint) {
        setTimeout(print, 300);
    }
});
</script>

<template>
    <Head :title="`Receipt ${receipt.order.order_number}`" />

    <div class="min-h-svh bg-[#f3eee4] py-8 print:bg-white print:py-0">
        <p
            class="mx-auto mb-6 flex w-fit items-center gap-3 rounded-lg border border-[#e4ddd0] bg-white px-3 py-2 text-sm text-[#5e6472] shadow-(--shadow-card) print:hidden"
        >
            <button
                type="button"
                class="cursor-pointer rounded-md bg-brevon-navy px-4 py-2 font-medium text-brevon-cream transition-colors hover:bg-brevon-navy-dark"
                @click="print"
            >
                Print
            </button>
            <span>80 mm receipt printer · close this tab when done</span>
        </p>
        <div
            class="mx-auto w-fit border-t-4 border-brevon-gold bg-white shadow-(--shadow-raised) print:border-0 print:shadow-none"
        >
            <ReceiptView :receipt="receipt" />
        </div>
    </div>
</template>
