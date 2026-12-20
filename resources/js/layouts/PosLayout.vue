<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    LayoutDashboard,
    LogOut,
    ReceiptText,
    ShoppingCart,
    Timer,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { getInitials } from '@/composables/useInitials';
import { usePermissions } from '@/composables/usePermissions';
import { landing, logout } from '@/routes';
import { index as posIndex } from '@/routes/pos';
import { index as ordersIndex } from '@/routes/pos/orders';
import { shift as shiftPage } from '@/routes/staff';

const page = usePage();
const user = computed(() => page.props.auth.user);
const activeShift = computed(() => page.props.activeShift);
const { can } = usePermissions();
const { isCurrentUrl } = useCurrentUrl();

// Counter clock (Asia/Manila). Display only.
const now = ref(new Date());
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    timer = setInterval(() => (now.value = new Date()), 15_000);
});
onBeforeUnmount(() => clearInterval(timer));
const clock = computed(() =>
    new Intl.DateTimeFormat('en-PH', {
        timeZone: 'Asia/Manila',
        hour: 'numeric',
        minute: '2-digit',
    }).format(now.value),
);

const tab = (active: boolean) => [
    'inline-flex min-h-11 shrink-0 items-center gap-2 rounded-md px-3.5 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brevon-gold-light',
    active
        ? 'bg-brevon-gold text-brevon-navy-dark'
        : 'text-brevon-cream/80 hover:bg-white/[0.06] hover:text-white',
];
</script>

<template>
    <!-- Full-screen cashier layout (prompt §4). Minimal navigation by design. -->
    <div class="flex h-svh flex-col bg-background text-foreground">
        <header
            class="flex h-16 shrink-0 items-center gap-4 border-b-2 border-brevon-gold bg-brevon-navy-dark px-4 text-brevon-cream"
        >
            <AppLogoIcon
                class="size-10 ring-2 ring-brevon-gold/70 ring-offset-2 ring-offset-brevon-navy-dark"
                alt=""
            />
            <div class="min-w-0 flex-1 leading-tight">
                <p class="font-display text-xl text-white">Brevon POS</p>
                <p
                    class="flex items-center gap-1.5 truncate text-xs text-brevon-cream/70"
                    data-test="pos-shift-context"
                >
                    <template v-if="activeShift">
                        <span
                            class="size-1.5 shrink-0 rounded-full bg-emerald-400"
                            aria-hidden="true"
                        />
                        <span class="truncate"
                            ><span class="text-brevon-gold-light"
                                >{{ activeShift.location_code }} ·
                                {{ activeShift.location }}</span
                            >
                            · {{ activeShift.terminal }} · Shift
                            {{ activeShift.number }}</span
                        >
                    </template>
                    <template v-else>
                        <span
                            class="size-1.5 shrink-0 rounded-full bg-brevon-cream/40"
                            aria-hidden="true"
                        />
                        No open shift
                    </template>
                </p>
            </div>
            <nav class="flex shrink-0 items-center gap-1" aria-label="POS">
                <Link
                    v-if="activeShift"
                    :href="posIndex()"
                    :class="tab(isCurrentUrl(posIndex()))"
                >
                    <ShoppingCart class="size-4" aria-hidden="true" />
                    <span class="hidden md:inline">Sale</span>
                </Link>
                <Link
                    v-if="can('orders.view')"
                    :href="ordersIndex()"
                    :class="tab(isCurrentUrl(ordersIndex(), undefined, true))"
                    data-test="pos-orders-link"
                >
                    <ReceiptText class="size-4" aria-hidden="true" />
                    <span class="hidden md:inline">Orders</span>
                </Link>
                <Link
                    v-if="can('shifts.open') || can('shifts.close')"
                    :href="shiftPage()"
                    :class="tab(isCurrentUrl(shiftPage()))"
                >
                    <Timer class="size-4" aria-hidden="true" />
                    <span class="hidden md:inline">Shift</span>
                </Link>
                <Link
                    v-if="can('dashboard.view')"
                    :href="landing()"
                    :class="tab(false)"
                >
                    <LayoutDashboard class="size-4" aria-hidden="true" />
                    <span class="hidden md:inline">Back office</span>
                </Link>
            </nav>
            <div
                class="hidden items-center gap-3 border-l border-white/15 pl-4 lg:flex"
            >
                <div class="text-right leading-tight">
                    <p class="text-sm font-medium text-white">
                        {{ user.name }}
                    </p>
                    <p class="text-xs text-brevon-cream/60 tabular-nums">
                        {{ clock }}
                    </p>
                </div>
                <span
                    class="grid size-9 place-items-center rounded-full bg-brevon-gold text-xs font-semibold text-brevon-navy-dark"
                    aria-hidden="true"
                    >{{ getInitials(user.name) }}</span
                >
            </div>
            <Link
                :href="logout()"
                as="button"
                class="inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-2 rounded-md border border-white/20 px-3 text-sm font-medium text-brevon-cream/85 transition-colors hover:bg-white/[0.06] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brevon-gold-light"
                @click="router.flushAll()"
                data-test="pos-logout-button"
            >
                <LogOut class="size-4" aria-hidden="true" />
                <span class="hidden md:inline">Log out</span>
            </Link>
        </header>
        <main class="flex min-h-0 flex-1 flex-col overflow-y-auto">
            <slot />
        </main>
        <Toaster />
    </div>
</template>
