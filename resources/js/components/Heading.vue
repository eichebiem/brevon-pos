<script setup lang="ts">
type Props = {
    title: string;
    description?: string;
    eyebrow?: string;
    variant?: 'default' | 'small';
};

withDefaults(defineProps<Props>(), {
    variant: 'default',
});
</script>

<template>
    <!-- default: page header (h1) like the admin pages; small: card section title (h2). -->
    <header
        v-if="variant === 'default'"
        class="flex flex-wrap items-end justify-between gap-4 border-b border-border pb-4"
    >
        <div>
            <p v-if="eyebrow" class="eyebrow">{{ eyebrow }}</p>
            <h1
                class="font-display text-3xl text-brevon-navy md:text-4xl dark:text-brevon-cream"
            >
                {{ title }}
            </h1>
            <p v-if="description" class="text-sm text-muted-foreground">
                {{ description }}
            </p>
        </div>
        <slot />
    </header>
    <header v-else class="space-y-1">
        <h2
            class="font-display text-lg text-brevon-navy dark:text-brevon-cream"
        >
            {{ title }}
        </h2>
        <p v-if="description" class="text-sm text-muted-foreground">
            {{ description }}
        </p>
    </header>
</template>
