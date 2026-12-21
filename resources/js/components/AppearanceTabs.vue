<script setup lang="ts">
import { Monitor, Moon, Sun } from '@lucide/vue';
import { useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();

const tabs = [
    { value: 'light', Icon: Sun, label: 'Light' },
    { value: 'dark', Icon: Moon, label: 'Dark' },
    { value: 'system', Icon: Monitor, label: 'System' },
] as const;
</script>

<template>
    <div
        class="inline-flex gap-1 rounded-lg border border-border bg-muted p-1"
        role="group"
        aria-label="Appearance"
    >
        <button
            v-for="{ value, Icon, label } in tabs"
            :key="value"
            type="button"
            :aria-pressed="appearance === value"
            @click="updateAppearance(value)"
            :class="[
                'flex min-h-11 cursor-pointer items-center rounded-md px-3.5 font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                appearance === value
                    ? 'bg-brevon-navy text-white shadow-(--shadow-card) dark:bg-brevon-gold-light dark:text-brevon-navy-dark'
                    : 'text-muted-foreground hover:bg-card hover:text-foreground',
            ]"
        >
            <component :is="Icon" class="-ml-1 h-4 w-4" aria-hidden="true" />
            <span class="ml-1.5 text-sm">{{ label }}</span>
        </button>
    </div>
</template>
