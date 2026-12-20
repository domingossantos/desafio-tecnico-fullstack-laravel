import { Link } from '@inertiajs/react';
import { BrandMark, ReceiptCheckIcon } from '@/components/brand-mark';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSplitLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="min-h-svh bg-background lg:grid lg:grid-cols-[46%_54%]">
            <aside className="relative hidden overflow-hidden auth-brand-panel px-[46px] pt-[38px] pb-[34px] text-sidebar-foreground lg:flex lg:flex-col">
                <ReceiptCheckIcon
                    strokeWidth={0.7}
                    className="pointer-events-none absolute -right-16 -bottom-[70px] size-[360px] rotate-[-7deg] text-sidebar-primary opacity-[0.16]"
                />

                <Link
                    href={home()}
                    className="relative z-10 inline-flex w-fit items-center gap-2.5 rounded-md text-sidebar-foreground focus-visible:ring-[3px] focus-visible:ring-sidebar-ring focus-visible:outline-none"
                >
                    <BrandMark size="md" tone="mint" />
                    <span className="text-[20px] leading-none font-semibold tracking-[-0.025em] text-sidebar-foreground">
                        Reembolsos
                    </span>
                </Link>
            </aside>

            <div className="flex min-h-svh flex-col bg-background">
                <div className="relative overflow-hidden auth-brand-panel px-5 pt-5 pb-7 text-sidebar-foreground lg:hidden">
                    <ReceiptCheckIcon
                        strokeWidth={0.7}
                        className="pointer-events-none absolute -right-[70px] -bottom-[70px] size-[200px] rotate-[-7deg] text-sidebar-primary opacity-[0.16]"
                    />
                    <Link
                        href={home()}
                        className="relative z-10 inline-flex w-fit items-center gap-2.5 rounded-md text-sidebar-foreground focus-visible:ring-[3px] focus-visible:ring-sidebar-ring focus-visible:outline-none"
                    >
                        <BrandMark size="md" tone="mint" />
                        <span className="text-[17px] leading-none font-semibold tracking-[-0.025em] text-sidebar-foreground">
                            Reembolsos
                        </span>
                    </Link>
                </div>

                <main className="flex flex-1 items-center justify-center px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
                    <div className="w-full max-w-[400px]">
                        <div className="rounded-[18px] border border-border bg-card p-6 text-card-foreground shadow-card sm:p-7">
                            <div className="text-[11px] leading-[1.4] font-semibold tracking-[0.10em] text-primary uppercase">
                                Reembolsos
                            </div>

                            {title && (
                                <h1 className="mt-1.5 text-[21px] leading-[1.15] font-semibold tracking-[-0.026em] text-foreground sm:text-[25px]">
                                    {title}
                                </h1>
                            )}

                            {description && (
                                <p className="mt-1.5 text-[13.5px] leading-[1.5] text-muted-foreground">
                                    {description}
                                </p>
                            )}

                            <div className="mt-5">{children}</div>
                        </div>
                    </div>
                </main>
            </div>
        </div>
    );
}
