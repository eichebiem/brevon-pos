<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarDays, ShoppingCart } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { usePermissions } from '@/composables/usePermissions';
import { index as pos } from '@/routes/pos';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const { can } = usePermissions();

// Business date and time (Asia/Manila). Display only.
const now = ref(new Date());
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    timer = setInterval(() => (now.value = new Date()), 30_000);
});
onBeforeUnmount(() => clearInterval(timer));
const stamp = computed(() =>
    new Intl.DateTimeFormat('en-PH', {
        timeZone: 'Asia/Manila',
        weekday: 'short',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    }).format(now.value),
);
</script>

<template>
    <header
        class="sticky top-0 z-20 flex h-16 shrink-0 items-center gap-3 border-b border-border bg-card px-4 md:px-6"
    >
        <SidebarTrigger class="-ml-1 text-muted-foreground" />
        <span class="h-6 w-px bg-border" aria-hidden="true" />
        <div class="min-w-0 flex-1">
            <Breadcrumbs
                v-if="breadcrumbs && breadcrumbs.length > 0"
                :breadcrumbs="breadcrumbs"
            />
        </div>
        <span
            class="hidden items-center gap-2 text-sm text-muted-foreground md:flex"
        >
            <CalendarDays class="size-4" aria-hidden="true" />
            {{ stamp }}
        </span>
        <Link
            v-if="can('pos.access')"
            :href="pos()"
            class="inline-flex h-11 items-center gap-2 rounded-md bg-brevon-gold px-4 text-sm font-semibold text-brevon-navy-dark shadow-xs transition-colors hover:bg-brevon-gold-light focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
        >
            <ShoppingCart class="size-4" aria-hidden="true" />
            <span class="hidden sm:inline">Open POS</span>
        </Link>
    </header>
</template>
