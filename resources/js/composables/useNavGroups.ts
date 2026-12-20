import {
    Activity,
    ArrowLeftRight,
    ChartColumn,
    Coins,
    BadgePercent,
    ClipboardCheck,
    Croissant,
    FolderTree,
    History,
    LayoutGrid,
    MapPin,
    Package,
    ScrollText,
    Settings2,
    ShieldCheck,
    ShoppingCart,
    Timer,
    Trash2,
    Truck,
    Undo2,
    Users,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import { usePermissions } from '@/composables/usePermissions';
import { dashboard } from '@/routes';
import { index as auditIndex } from '@/routes/admin/audit';
import { index as categoriesIndex } from '@/routes/admin/categories';
import { movements, stock } from '@/routes/admin/inventory';
import { index as adjustmentsIndex } from '@/routes/admin/inventory/adjustments';
import { index as dispatchesIndex } from '@/routes/admin/inventory/dispatches';
import { logs as systemLogs } from '@/routes/admin/system';
import { index as locationsIndex } from '@/routes/admin/locations';
import { index as paymentMethodsIndex } from '@/routes/admin/payment-methods';
import { index as productsIndex } from '@/routes/admin/products';
import {
    sales as salesReport,
    show as showReport,
} from '@/routes/admin/reports';
import { edit as storeSettings } from '@/routes/admin/settings';
import { index as discountsIndex } from '@/routes/admin/discounts';
import { index as rolesIndex } from '@/routes/admin/roles';
import { index as shiftsIndex } from '@/routes/admin/shifts';
import { index as usersIndex } from '@/routes/admin/users';
import { index as pos } from '@/routes/pos';
import { shift } from '@/routes/staff';
import type { NavItem } from '@/types';

export type NavGroup = { label: string; items: NavItem[] };

export function useNavGroups() {
    const { can } = usePermissions();

    // Links are hidden by permission for convenience only; every route is
    // enforced on the server (FR-007). "a|b" means either permission.
    const visible = (items: NavItem[]) =>
        items.filter(
            (item) => !item.permission || item.permission.split('|').some(can),
        );

    const operations = computed(() =>
        visible([
            {
                title: 'Dashboard',
                href: dashboard(),
                icon: LayoutGrid,
                permission: 'dashboard.view',
            },
            {
                title: 'POS',
                href: pos(),
                icon: ShoppingCart,
                permission: 'pos.access',
            },
            {
                title: 'My shift',
                href: shift(),
                icon: Timer,
                permission: 'shifts.open',
            },
            {
                title: 'Shifts',
                href: shiftsIndex(),
                icon: Coins,
                permission: 'shifts.review',
            },
        ]),
    );

    const catalog = computed(() =>
        visible([
            {
                title: 'Products',
                href: productsIndex(),
                icon: Croissant,
                permission: 'products.view',
            },
            {
                title: 'Categories',
                href: categoriesIndex(),
                icon: FolderTree,
                permission: 'products.view',
            },
        ]),
    );

    const inventory = computed(() =>
        visible([
            {
                title: 'Stock on hand',
                href: stock(),
                icon: Package,
                permission: 'inventory.view',
            },
            {
                title: 'Stock movements',
                href: movements(),
                icon: History,
                permission: 'inventory.view',
            },
            {
                title: 'Counts & adjustments',
                href: adjustmentsIndex(),
                icon: ClipboardCheck,
                permission: 'inventory.adjust',
            },
            {
                title: 'Dispatches',
                href: dispatchesIndex(),
                icon: Truck,
                permission: 'inventory.view',
            },
        ]),
    );

    const reports = computed(() =>
        visible([
            {
                title: 'Sales report',
                href: salesReport(),
                icon: ChartColumn,
                permission: 'reports.sales',
            },
            {
                title: 'Refunds & voids',
                href: showReport('refunds'),
                icon: Undo2,
                permission: 'reports.sales',
            },
            {
                title: 'Discounts given',
                href: showReport('discounts'),
                icon: BadgePercent,
                permission: 'reports.sales',
            },
            {
                title: 'Cash differences',
                href: showReport('cash-variance'),
                icon: Coins,
                permission: 'reports.sales',
            },
            {
                title: 'Stock in & out',
                href: showReport('stock-movements'),
                icon: ArrowLeftRight,
                permission: 'reports.inventory',
            },
            {
                title: 'Waste',
                href: showReport('waste'),
                icon: Trash2,
                permission: 'reports.inventory',
            },
        ]),
    );

    const administration = computed(() =>
        visible([
            {
                title: 'Locations',
                href: locationsIndex(),
                icon: MapPin,
                permission: 'locations.manage',
            },
            {
                title: 'Store settings',
                href: storeSettings(),
                icon: Settings2,
                permission: 'settings.manage',
            },
            {
                title: 'Payment methods',
                href: paymentMethodsIndex(),
                icon: Wallet,
                permission: 'settings.manage',
            },
            {
                title: 'Discounts',
                href: discountsIndex(),
                icon: BadgePercent,
                permission: 'settings.manage',
            },
            {
                title: 'Users',
                href: usersIndex(),
                icon: Users,
                permission: 'users.manage',
            },
            {
                title: 'Roles',
                href: rolesIndex(),
                icon: ShieldCheck,
                permission: 'roles.manage',
            },
            {
                title: 'Audit log',
                href: auditIndex(),
                icon: ScrollText,
                permission: 'audit.view',
            },
            {
                title: 'System logs',
                href: systemLogs(),
                icon: Activity,
                permission: 'system.logs',
            },
        ]),
    );

    const groups = computed<NavGroup[]>(() =>
        [
            { label: 'Operations', items: operations.value },
            { label: 'Inventory', items: inventory.value },
            { label: 'Reports', items: reports.value },
            { label: 'Catalog', items: catalog.value },
            { label: 'Administration', items: administration.value },
        ].filter((g) => g.items.length > 0),
    );

    return { operations, inventory, reports, catalog, administration, groups };
}
