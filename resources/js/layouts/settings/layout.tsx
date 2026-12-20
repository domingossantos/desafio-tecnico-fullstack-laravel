import { Link } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Perfil',
        href: edit(),
        icon: null,
    },
    {
        title: 'Segurança',
        href: editSecurity(),
        icon: null,
    },
    {
        title: 'Aparência',
        href: editAppearance(),
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    // When server-side rendering, we only render the layout on the client...
    if (typeof window === 'undefined') {
        return null;
    }

    return (
        <div className="w-full">
            <Heading
                title="Configurações"
                description="Gerencie seu perfil e as configurações da conta"
            />

            <div className="flex flex-col gap-6 lg:flex-row lg:gap-10">
                <aside className="w-full lg:w-52 lg:shrink-0">
                    <nav
                        className="flex flex-row flex-wrap gap-1 lg:flex-col"
                        aria-label="Configurações"
                    >
                        {sidebarNavItems.map((item, index) => {
                            const isActive = isCurrentOrParentUrl(item.href);

                            return (
                                <Button
                                    key={`${toUrl(item.href)}-${index}`}
                                    size="sm"
                                    variant="ghost"
                                    asChild
                                    className={cn(
                                        'h-10 w-auto justify-start rounded-[10px] px-3 text-[13px] font-medium text-muted-foreground hover:bg-muted hover:text-foreground max-sm:h-11 max-sm:flex-1 lg:w-full',
                                        isActive &&
                                            'bg-primary-soft font-semibold text-primary-soft-foreground hover:bg-primary-soft hover:text-primary-soft-foreground',
                                    )}
                                >
                                    <Link
                                        href={item.href}
                                        aria-current={
                                            isActive ? 'page' : undefined
                                        }
                                    >
                                        {item.icon && (
                                            <item.icon
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        )}
                                        {item.title}
                                    </Link>
                                </Button>
                            );
                        })}
                    </nav>
                </aside>

                <Separator className="my-1 lg:hidden" />

                <div className="min-w-0 flex-1">
                    <section className="max-w-2xl space-y-6">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
