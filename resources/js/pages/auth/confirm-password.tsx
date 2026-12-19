import { Form, Head, Link } from "@inertiajs/react";
import { ArrowLeft } from "lucide-react";
import InputError from "@/components/input-error";
import PasswordInput from "@/components/password-input";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { Spinner } from "@/components/ui/spinner";
import AuthLayout from "@/layouts/auth-layout";
import { store } from "@/routes/password/confirm";
import { edit as editProfile } from "@/routes/profile";

export default function ConfirmPassword() {
    return (
        <AuthLayout
            title="Confirme sua senha"
            description="Esta é uma área protegida. Confirme sua senha para continuar."
        >
            <Head title="Confirmar senha" />

            <Form {...store.form()} resetOnSuccess={["password"]}>
                {({ processing, errors }) => (
                    <div className="space-y-6">
                        <div className="grid gap-2">
                            <Label htmlFor="password">Senha</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                placeholder="Senha"
                                autoComplete="current-password"
                                autoFocus
                            />

                            <InputError message={errors.password} />
                        </div>

                        <div className="flex flex-col gap-3">
                            <Button
                                className="w-full"
                                disabled={processing}
                                data-test="confirm-password-button"
                            >
                                {processing && <Spinner />}
                                Confirmar senha
                            </Button>

                            <Button variant="ghost" className="w-full" asChild>
                                <Link
                                    href={editProfile()}
                                    data-test="confirm-password-back"
                                >
                                    <ArrowLeft />
                                    Voltar para as configurações
                                </Link>
                            </Button>
                        </div>
                    </div>
                )}
            </Form>
        </AuthLayout>
    );
}
