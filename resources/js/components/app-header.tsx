import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    FileText,
    Folder,
    LayoutGrid,
    Menu,
    Search,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    NavigationMenu,
    NavigationMenuItem,
    NavigationMenuList,
    navigationMenuTriggerStyle,
} from '@/components/ui/navigation-menu';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { UserMenuContent } from '@/components/user-menu-content';
import { isNavItemActive, useCurrentUrl } from '@/hooks/use-current-url';
import { useInitials } from '@/hooks/use-initials';
import { cn, toUrl } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as reimbursementRequestsIndex } from '@/routes/reimbursement-requests';
import type { BreadcrumbItem, NavItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

const mainNavItems: NavItem[] = [
    {
        title: 'Painel',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Solicitações',
        href: reimbursementRequestsIndex(),
        icon: FileText,
    },
];

const rightNavItems: NavItem[] = [
    {
        title: 'Repositório',
        href: 'https://github.com/skay1994/desafio-tecnico-fullstack-laravel',
        icon: Folder,
    },
    {
        title: 'Documentação',
        href: 'https://github.com/skay1994/desafio-tecnico-fullstack-laravel#readme',
        icon: BookOpen,
    },
];

const activeItemStyles = 'bg-muted text-foreground';

export function AppHeader({ breadcrumbs = [] }: Props) {
    const page = usePage();
    const { auth } = page.props;
    const getInitials = useInitials();
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const isItemActive = (href: NavItem['href']) =>
        isNavItemActive(href, isCurrentUrl, isCurrentOrParentUrl);

    return (
        <>
            <div className="border-b border-border bg-background">
                <div className="mx-auto flex h-16 items-center px-4 md:max-w-7xl md:px-8">
                    {/* Mobile Menu */}
                    <div className="lg:hidden">
                        <Sheet>
                            <SheetTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="mr-2 size-10"
                                    aria-label="Abrir menu de navegação"
                                >
                                    <Menu
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </Button>
                            </SheetTrigger>
                            <SheetContent
                                side="left"
                                className="flex h-full w-64 flex-col items-stretch justify-between border-sidebar-border bg-sidebar text-sidebar-foreground"
                            >
                                <SheetHeader className="flex justify-start text-left">
                                    <SheetTitle className="sr-only">
                                        Menu de navegação
                                    </SheetTitle>
                                    <SheetDescription className="sr-only">
                                        Links de navegação principal e de
                                        recursos
                                    </SheetDescription>
                                    <AppLogo tone="mint" />
                                </SheetHeader>
                                <div className="flex h-full flex-1 flex-col space-y-4 p-4">
                                    <div className="flex h-full flex-col justify-between text-sm">
                                        <nav
                                            aria-label="Principal"
                                            className="flex flex-col space-y-1"
                                        >
                                            {mainNavItems.map((item) => (
                                                <Link
                                                    key={item.title}
                                                    href={item.href}
                                                    aria-current={
                                                        isItemActive(item.href)
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                    className={cn(
                                                        'flex h-11 items-center gap-2.5 rounded-[10px] px-2.5 text-[13.5px] font-medium text-sidebar-foreground/85 transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring focus-visible:outline-none',
                                                        isItemActive(
                                                            item.href,
                                                        ) &&
                                                            'bg-sidebar-accent font-semibold text-sidebar-accent-foreground',
                                                    )}
                                                >
                                                    {item.icon && (
                                                        <item.icon
                                                            className="size-[18px]"
                                                            aria-hidden="true"
                                                        />
                                                    )}
                                                    <span>{item.title}</span>
                                                </Link>
                                            ))}
                                        </nav>

                                        <nav
                                            aria-label="Recursos"
                                            className="flex flex-col space-y-1"
                                        >
                                            {rightNavItems.map((item) => (
                                                <a
                                                    key={item.title}
                                                    href={toUrl(item.href)}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="flex h-11 items-center gap-2.5 rounded-[10px] px-2.5 text-[13.5px] font-medium text-sidebar-muted transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground focus-visible:ring-2 focus-visible:ring-sidebar-ring focus-visible:outline-none"
                                                >
                                                    {item.icon && (
                                                        <item.icon
                                                            className="size-[18px]"
                                                            aria-hidden="true"
                                                        />
                                                    )}
                                                    <span>{item.title}</span>
                                                </a>
                                            ))}
                                        </nav>
                                    </div>
                                </div>
                            </SheetContent>
                        </Sheet>
                    </div>

                    <Link
                        href={dashboard()}
                        prefetch
                        className="flex items-center space-x-2 rounded-md focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    >
                        <AppLogo tone="default" />
                    </Link>

                    {/* Desktop Navigation */}
                    <div className="ml-6 hidden h-full items-center space-x-6 lg:flex">
                        <NavigationMenu className="flex h-full items-stretch">
                            <NavigationMenuList className="flex h-full items-stretch space-x-2">
                                {mainNavItems.map((item, index) => (
                                    <NavigationMenuItem
                                        key={index}
                                        className="relative flex h-full items-center"
                                    >
                                        <Link
                                            href={item.href}
                                            aria-current={
                                                isItemActive(item.href)
                                                    ? 'page'
                                                    : undefined
                                            }
                                            className={cn(
                                                navigationMenuTriggerStyle(),
                                                isItemActive(item.href)
                                                    ? activeItemStyles
                                                    : null,
                                                'h-9 cursor-pointer px-3',
                                            )}
                                        >
                                            {item.icon && (
                                                <item.icon
                                                    className="mr-2 size-4"
                                                    aria-hidden="true"
                                                />
                                            )}
                                            {item.title}
                                        </Link>
                                        {isItemActive(item.href) && (
                                            <div
                                                className="absolute bottom-0 left-0 h-0.5 w-full translate-y-px bg-primary"
                                                aria-hidden="true"
                                            ></div>
                                        )}
                                    </NavigationMenuItem>
                                ))}
                            </NavigationMenuList>
                        </NavigationMenu>
                    </div>

                    <div className="ml-auto flex items-center space-x-2">
                        <div className="relative flex items-center space-x-1">
                            <Button
                                variant="ghost"
                                size="icon"
                                className="group cursor-pointer"
                                aria-label="Buscar"
                            >
                                <Search
                                    className="size-5 opacity-80 group-hover:opacity-100"
                                    aria-hidden="true"
                                />
                            </Button>
                            <div className="ml-1 hidden gap-1 lg:flex">
                                {rightNavItems.map((item) => (
                                    <Tooltip key={item.title}>
                                        <TooltipTrigger>
                                            <a
                                                href={toUrl(item.href)}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="group inline-flex size-10 items-center justify-center rounded-[10px] bg-transparent p-0 text-sm font-medium text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-50"
                                            >
                                                <span className="sr-only">
                                                    {item.title}
                                                </span>
                                                {item.icon && (
                                                    <item.icon
                                                        className="size-5 opacity-80 group-hover:opacity-100"
                                                        aria-hidden="true"
                                                    />
                                                )}
                                            </a>
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            <p>{item.title}</p>
                                        </TooltipContent>
                                    </Tooltip>
                                ))}
                            </div>
                        </div>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="ghost"
                                    className="size-10 rounded-full p-1"
                                >
                                    <Avatar className="size-8 overflow-hidden rounded-full">
                                        <AvatarImage
                                            src={auth.user.avatar}
                                            alt={auth.user.name}
                                        />
                                        <AvatarFallback className="rounded-full bg-primary-soft text-[11.5px] font-semibold text-primary-soft-foreground">
                                            {getInitials(auth.user.name)}
                                        </AvatarFallback>
                                    </Avatar>
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent className="w-56" align="end">
                                <UserMenuContent user={auth.user} />
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>
            </div>
            {breadcrumbs.length > 1 && (
                <div className="flex w-full border-b border-border">
                    <div className="mx-auto flex h-12 w-full items-center justify-start px-4 text-muted-foreground md:max-w-7xl md:px-8">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                </div>
            )}
        </>
    );
}
