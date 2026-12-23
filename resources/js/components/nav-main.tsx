import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

type NavSectionProps = {
    label: string;
    icon: LucideIcon;
    items: NavItem[];
};

/**
 * One sidebar section. Click the heading to open or close its links.
 * The section that holds the current page opens automatically.
 */
export function NavSection({ label, icon: Icon, items }: NavSectionProps) {
    const { currentUrl } = useCurrentUrl();
    const { state } = useSidebar();

    // The best match is the item with the longest matching path, so a parent
    // link such as /sales is not highlighted while /sales/leads is open.
    const activeHref = items
        .map((item) => toUrl(item.href).split('?')[0])
        .filter(
            (href) => currentUrl === href || currentUrl.startsWith(href + '/'),
        )
        .sort((a, b) => b.length - a.length)[0];

    const hasActive = Boolean(activeHref);
    const [open, setOpen] = useState(hasActive);
    const [lastActive, setLastActive] = useState(hasActive);

    // Open the section when the user navigates into it from elsewhere.
    if (hasActive !== lastActive) {
        setLastActive(hasActive);

        if (hasActive) {
            setOpen(true);
        }
    }

    if (items.length === 0) {
        return null;
    }

    const links = items.map((item) => (
        <SidebarMenuSubItem key={item.title}>
            <SidebarMenuSubButton
                asChild
                isActive={toUrl(item.href).split('?')[0] === activeHref}
            >
                <Link href={item.href} prefetch>
                    <span>{item.title}</span>
                </Link>
            </SidebarMenuSubButton>
        </SidebarMenuSubItem>
    ));

    // With the sidebar collapsed to icons there is no room for a sub menu,
    // so each section shows as one icon that opens its first page.
    if (state === 'collapsed') {
        return (
            <SidebarGroup className="px-2 py-0">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            isActive={hasActive}
                            tooltip={{ children: label }}
                        >
                            <Link href={items[0].href} prefetch>
                                <Icon />
                                <span>{label}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarGroup>
        );
    }

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarMenu>
                <Collapsible open={open} onOpenChange={setOpen} asChild>
                    <SidebarMenuItem>
                        <CollapsibleTrigger asChild>
                            <SidebarMenuButton
                                isActive={hasActive && !open}
                                tooltip={{ children: label }}
                            >
                                <Icon />
                                <span>{label}</span>
                                <ChevronRight
                                    className={`ml-auto transition-transform ${open ? 'rotate-90' : ''}`}
                                />
                            </SidebarMenuButton>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <SidebarMenuSub>{links}</SidebarMenuSub>
                        </CollapsibleContent>
                    </SidebarMenuItem>
                </Collapsible>
            </SidebarMenu>
        </SidebarGroup>
    );
}

/** A single link that is not inside a section (for example Dashboard). */
export function NavSingle({ item }: { item: NavItem }) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        asChild
                        isActive={isCurrentOrParentUrl(item.href)}
                        tooltip={{ children: item.title }}
                    >
                        <Link href={item.href} prefetch>
                            {item.icon && <item.icon />}
                            <span>{item.title}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>
    );
}
