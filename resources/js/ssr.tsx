import { createInertiaApp } from '@inertiajs/react';
import createServer from '@inertiajs/react/server';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import ReactDOMServer from 'react-dom/server';
import { TooltipProvider } from '@/components/ui/tooltip';
import { setServerAppearance } from '@/hooks/use-appearance';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createServer((page) => {
    const appearance = (page.props as { appearance?: unknown }).appearance;

    return createInertiaApp({
        page,
        render: (element) => {
            // Define o snapshot apenas imediatamente antes do render síncrono
            // para que requisições SSR concorrentes não se sobrescrevam.
            setServerAppearance(appearance);

            return ReactDOMServer.renderToString(element);
        },
        title: (title) => (title ? `${title} - ${appName}` : appName),
        resolve: (name) =>
            resolvePageComponent(
                `./pages/${name}.tsx`,
                import.meta.glob('./pages/**/*.tsx'),
            ),
        setup: ({ App, props }) => {
            return (
                <TooltipProvider delayDuration={0}>
                    <App {...props} />
                </TooltipProvider>
            );
        },
    });
});
