import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    Building2,
    LayoutDashboard,
    Settings,
    Wallet,
    Wrench,
    BriefcaseBusiness,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavSection, NavSingle } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as inventoryIndex } from '@/routes/inventory';
import { index as leasesIndex } from '@/routes/leases';
import { index as maintenanceIndex } from '@/routes/maintenance';
import { index as propertiesIndex } from '@/routes/properties';
import { index as reportsIndex } from '@/routes/reports';
import { index as serviceListIndex } from '@/routes/service-list';
import { index as serviceTeamIndex } from '@/routes/service-team';
import { index as tenantsIndex } from '@/routes/tenants';
import { index as unitsIndex } from '@/routes/units';
import { index as workOrdersIndex } from '@/routes/work-orders';
import type { NavItem } from '@/types';

const dashboardNavItem: NavItem = {
    title: 'Dashboard',
    href: dashboard(),
    icon: LayoutDashboard,
};

const propertyNavItems: NavItem[] = [
    { title: 'Properties', href: propertiesIndex() },
    { title: 'Units', href: unitsIndex() },
    { title: 'Tenants', href: tenantsIndex() },
    { title: 'Leases', href: leasesIndex() },
    { title: 'Rent Collections', href: '/finance/rent' },
    { title: 'Property Owners', href: '/finance/owners' },
    { title: 'Owner Expenses', href: '/finance/property-expenses' },
    { title: 'Owner Payouts', href: '/finance/owner-payouts' },
];

const operationsNavItems: NavItem[] = [
    { title: 'Website Requests', href: '/repair-requests' },
    { title: 'Maintenance', href: maintenanceIndex() },
    { title: 'Work Orders', href: workOrdersIndex() },
    { title: 'Vendors & Technicians', href: serviceTeamIndex() },
    { title: 'Service List', href: serviceListIndex() },
    { title: 'Inventory', href: inventoryIndex() },
];

const salesNavItems: NavItem[] = [
    { title: 'Overview', href: '/sales' },
    { title: 'Leads', href: '/sales/leads' },
    { title: 'Customers', href: '/sales/customers' },
    { title: 'Jobs', href: '/sales/jobs' },
    { title: 'Demo Requests', href: '/demo-requests' },
];

const financeNavItems: NavItem[] = [
    { title: 'Invoices', href: '/finance/invoices' },
    { title: 'Quotations', href: '/finance/quotations' },
    { title: 'Customer Payments', href: '/finance/payments' },
    { title: 'Expenses', href: '/finance/expenses' },
    { title: 'Job Profitability', href: '/finance/jobs' },
    { title: 'Technician Pay', href: '/finance/technicians' },
    { title: 'Commissions', href: '/finance/commissions' },
    { title: 'Payroll', href: '/finance/payroll' },
    { title: 'Cash Ledger', href: '/finance/ledger' },
    { title: 'Finance Settings', href: '/finance/settings' },
];

const reportsNavItems: NavItem[] = [
    { title: 'Overview', href: reportsIndex() },
    { title: 'Sales', href: '/reports/sales' },
    { title: 'Leads', href: '/reports/leads' },
    { title: 'Unpaid Invoices', href: '/reports/unpaid-invoices' },
    { title: 'Quotations', href: '/reports/quotations' },
];

const systemNavItems: NavItem[] = [
    { title: 'General Settings', href: '/settings-general' },
    { title: 'User Management', href: '/settings/users' },
    { title: 'Roles & Permissions', href: '/settings/roles' },
    { title: 'Audit Log', href: '/settings/audit-log' },
];

export function AppSidebar() {
    const { auth } = usePage<{ auth: { permissions: string[] } }>().props;
    const visible = (items: NavItem[]) =>
        items.filter((item) => {
            const href =
                typeof item.href === 'string' ? item.href : item.href.url;
            const path = href.split('?')[0];
            const settings: Record<string, string> = {
                '/repair-requests': 'maintenance.view',
                '/settings/users': 'users.manage',
                '/settings/roles': 'roles.manage',
                '/settings/audit-log': 'audit-log.view',
            };
            const topLevel = path.split('/')[1] || '';
            const permission =
                settings[path] ??
                (path.startsWith('/settings') || path === '/dashboard'
                    ? null
                    : topLevel + '.view');
            return !permission || auth.permissions.includes(permission);
        });
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavSingle item={dashboardNavItem} />
                <NavSection
                    label="Properties"
                    icon={Building2}
                    items={visible(propertyNavItems)}
                />
                <NavSection
                    label="Operations"
                    icon={Wrench}
                    items={visible(operationsNavItems)}
                />
                <NavSection
                    label="Sales & Jobs"
                    icon={BriefcaseBusiness}
                    items={visible(salesNavItems)}
                />
                <NavSection
                    label="Finance"
                    icon={Wallet}
                    items={visible(financeNavItems)}
                />
                <NavSection
                    label="Reports"
                    icon={BarChart3}
                    items={visible(reportsNavItems)}
                />
                <NavSection
                    label="Settings"
                    icon={Settings}
                    items={visible(systemNavItems)}
                />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
