import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    ChartCandlestick,
    LayoutGrid,
    LifeBuoy,
    ListOrdered,
    Server,
    Users,
    Wallet,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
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
import { index as tradingClients } from '@/routes/trading/clients';
import { index as tradingPlatforms } from '@/routes/trading/platforms';
import { index as tradingRecords } from '@/routes/trading/records';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

const tradingNavItems: NavItem[] = [
    { title: 'Clients', href: tradingClients(), icon: Users },
    { title: 'Accounts', href: tradingRecords('accounts'), icon: Wallet },
    {
        title: 'Positions',
        href: tradingRecords('positions'),
        icon: ChartCandlestick,
    },
    { title: 'Orders', href: tradingRecords('orders'), icon: ListOrdered },
    {
        title: 'Transactions',
        href: tradingRecords('transactions'),
        icon: ArrowLeftRight,
    },
    {
        title: 'Support tickets',
        href: tradingRecords('tickets'),
        icon: LifeBuoy,
    },
    { title: 'Platforms', href: tradingPlatforms(), icon: Server },
];

export function AppSidebar() {
    const { auth } = usePage().props;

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
                <NavMain items={mainNavItems} />
                {auth.canViewTrading && (
                    <NavMain label="Trading" items={tradingNavItems} />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
