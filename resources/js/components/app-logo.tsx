import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-9 items-center justify-center rounded-xl bg-linear-to-br from-indigo-500 to-violet-600 text-white shadow-md ring-1 shadow-indigo-500/30 ring-white/20 group-data-[collapsible=icon]:size-8">
                <AppLogoIcon className="size-5" />
            </div>
            <div className="ml-1 grid flex-1 text-left leading-tight">
                <span className="truncate text-[15px] font-semibold tracking-tight">
                    Reembolsos
                </span>
                <span className="truncate text-xs text-muted-foreground">
                    Gestão de despesas
                </span>
            </div>
        </>
    );
}
