<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import LocationSwitcher from '@/components/LocationSwitcher.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useNavGroups } from '@/composables/useNavGroups';
import { landing } from '@/routes';

// UI v2 uses AppTopNav; this sidebar is kept for the old layout only.
const { operations, inventory, reports, catalog, administration } =
    useNavGroups();
</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar" class="border-r-0">
        <SidebarHeader
            class="gap-3 border-b border-sidebar-border px-3 pt-4 pb-4"
        >
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        size="lg"
                        as-child
                        class="hover:bg-transparent active:bg-transparent"
                    >
                        <Link :href="landing()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <LocationSwitcher />
        </SidebarHeader>

        <SidebarContent class="gap-1 py-3">
            <NavMain
                v-if="operations.length"
                label="Operations"
                :items="operations"
            />
            <NavMain
                v-if="inventory.length"
                label="Inventory"
                :items="inventory"
            />
            <NavMain v-if="reports.length" label="Reports" :items="reports" />
            <NavMain v-if="catalog.length" label="Catalog" :items="catalog" />
            <NavMain
                v-if="administration.length"
                label="Administration"
                :items="administration"
            />
        </SidebarContent>

        <SidebarFooter class="border-t border-sidebar-border p-3">
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
