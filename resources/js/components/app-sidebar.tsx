import { NavFooter } from '@/components/nav-footer';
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
import { toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import { type GameTheme, type NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { BookOpen, Folder, LayoutGrid } from 'lucide-react';
import { CSSProperties } from 'react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: toUrl(dashboard()),
        icon: LayoutGrid,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: Folder,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

interface AppSidebarProps {
    theme?: GameTheme | null;
    backgroundImage?: string | null;
}

export function AppSidebar({ theme, backgroundImage }: AppSidebarProps) {
    const sidebarStyle: CSSProperties = theme
        ? ({
              '--sidebar-background': theme.surface,
              '--sidebar-foreground': '#ffffff',
              '--sidebar-primary': theme.primary,
              '--sidebar-accent': theme.accent + '20', // Low opacity accent
              '--sidebar-accent-foreground': theme.accent,
              '--sidebar-border': theme.accent + '40',
              '--sidebar-ring': theme.primary,
          } as CSSProperties)
        : {};

    return (
        <Sidebar
            collapsible="icon"
            variant="inset"
            style={sidebarStyle}
            className="bg-sidebar/90 backdrop-blur-xl border-r border-white/5 shadow-[0_20px_80px_rgba(0,0,0,0.5)]"
        >
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={toUrl(dashboard())} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>

            {backgroundImage && (
                <div
                    className="pointer-events-none absolute inset-0 z-[-1] opacity-10"
                    style={{
                        backgroundImage: `url(${backgroundImage})`,
                        backgroundSize: 'cover',
                        backgroundPosition: 'center',
                        maskImage:
                            'linear-gradient(to bottom, transparent, black)',
                        WebkitMaskImage:
                            'linear-gradient(to bottom, transparent, black)',
                    }}
                />
            )}
        </Sidebar>
    );
}
