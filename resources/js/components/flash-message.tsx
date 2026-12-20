import { usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

type Flash = {
    status?: string | null;
    error?: string | null;
};

export function FlashMessage() {
    const page = usePage();
    const flash = (page.props.flash ?? {}) as Flash;
    const status = flash.status ?? null;
    const error = flash.error ?? null;

    if (!status && !error) {
        return null;
    }

    return (
        <div className="mb-5 space-y-3">
            {status && (
                <Alert variant="success" role="status">
                    <CircleCheck aria-hidden="true" />
                    <AlertTitle>Sucesso</AlertTitle>
                    <AlertDescription>{status}</AlertDescription>
                </Alert>
            )}

            {error && (
                <Alert variant="destructive" role="alert">
                    <CircleAlert aria-hidden="true" />
                    <AlertTitle>Não foi possível concluir</AlertTitle>
                    <AlertDescription>{error}</AlertDescription>
                </Alert>
            )}
        </div>
    );
}

export default FlashMessage;
