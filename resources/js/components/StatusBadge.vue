<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
    tone: 'success' | 'warning' | 'neutral' | 'danger' | 'info';
}>();

// Text colours meet 4.5:1 on their tinted backgrounds.
const classes = computed(
    () =>
        ({
            success:
                'bg-emerald-100 dark:bg-emerald-950/40 text-emerald-900 dark:text-emerald-300',
            warning:
                'bg-amber-100 dark:bg-amber-950/40 text-amber-900 dark:text-amber-300',
            neutral: 'bg-secondary text-secondary-foreground',
            danger: 'bg-red-100 dark:bg-red-950/40 text-red-900 dark:text-red-300',
            info: 'bg-sky-100 dark:bg-sky-950/40 text-sky-900 dark:text-sky-300',
        })[props.tone],
);
</script>

<template>
    <span
        :class="[
            'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap',
            classes,
        ]"
        ><slot
    /></span>
</template>
