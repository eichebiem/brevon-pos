<script setup lang="ts">
import { ShieldCheck } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

withDefaults(
    defineProps<{
        title?: string;
        description?: string;
        /** Small label above the title, e.g. an error code. */
        eyebrow?: string;
        /** Show the "authorised staff only" note under the card. */
        notice?: boolean;
    }>(),
    { notice: true },
);

const year = new Date().getFullYear();
</script>

<template>
    <div class="grid min-h-svh bg-background lg:grid-cols-2">
        <!-- Brand panel (decorative; hidden on small screens). -->
        <aside
            class="relative hidden overflow-hidden bg-brevon-navy-dark text-brevon-cream lg:flex lg:flex-col lg:justify-between lg:p-14"
            aria-hidden="true"
        >
            <!-- Monogram watermark -->
            <span
                class="pointer-events-none absolute -right-16 -bottom-40 font-display text-[34rem] leading-none text-white/[0.035] select-none"
                >B</span
            >
            <div class="absolute inset-y-0 right-0 w-1 bg-brevon-gold" />

            <div class="relative flex items-center gap-3">
                <AppLogoIcon
                    class="size-12 ring-2 ring-brevon-gold/70 ring-offset-2 ring-offset-brevon-navy-dark"
                />
                <div class="leading-tight">
                    <p class="font-display text-xl text-white">Brevon</p>
                    <p
                        class="text-[0.65rem] font-medium tracking-[0.2em] text-brevon-gold-light uppercase"
                    >
                        Doughnuts &amp; Coffee
                    </p>
                </div>
            </div>

            <div class="relative max-w-md">
                <span class="mb-6 block h-px w-16 bg-brevon-gold" />
                <p class="font-display text-5xl leading-tight text-white">
                    Point of sale and back office
                </p>
                <p class="mt-5 text-sm leading-relaxed text-brevon-cream/70">
                    Sales, cashier shifts, stock and reports for the main branch
                    and every pop-up location.
                </p>
            </div>

            <p class="relative text-xs text-brevon-cream/50">
                © {{ year }} Brevon Doughnuts &amp; Coffee
            </p>
        </aside>

        <!-- Form -->
        <main class="flex items-center justify-center p-6 md:p-12">
            <div class="w-full max-w-sm animate-fade">
                <AppLogoIcon
                    class="mb-6 size-20 ring-1 ring-brevon-gold/60 lg:hidden"
                />
                <div
                    class="rounded-xl border border-t-4 border-border border-t-brevon-gold bg-card p-8 shadow-(--shadow-raised)"
                >
                    <div class="mb-7 space-y-1.5">
                        <p v-if="eyebrow" class="eyebrow">{{ eyebrow }}</p>
                        <h1
                            class="font-display text-3xl text-brevon-navy dark:text-brevon-cream"
                        >
                            {{ title }}
                        </h1>
                        <p class="text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                    <slot />
                </div>
                <p
                    v-if="notice"
                    class="mt-6 flex items-center justify-center gap-2 text-xs text-muted-foreground"
                >
                    <ShieldCheck class="size-3.5" aria-hidden="true" />
                    Authorised staff only. Sign-ins are recorded.
                </p>
            </div>
        </main>
    </div>
</template>
