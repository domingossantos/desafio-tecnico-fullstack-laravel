import { Transition } from '@headlessui/react';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Configurações do perfil',
        href: edit(),
    },
];

export default function Profile({
    mustVerifyEmail,
    status,
}: {
    mustVerifyEmail: boolean;
    status?: string;
}) {
    const { auth } = usePage().props;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Configurações do perfil" />

            <h1 className="sr-only">Configurações do perfil</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <SectionCard
                        title="Informações do perfil"
                        description="Atualize seu nome e endereço de e-mail"
                    >
                        <Form
                            {...ProfileController.update.form()}
                            options={{
                                preserveScroll: true,
                            }}
                            className="space-y-5"
                        >
                            {({ processing, recentlySuccessful, errors }) => (
                                <>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="name">Nome</Label>

                                        <Input
                                            id="name"
                                            className="block w-full"
                                            defaultValue={auth.user.name}
                                            name="name"
                                            required
                                            autoComplete="name"
                                            placeholder="Nome completo"
                                            aria-invalid={
                                                errors.name ? true : undefined
                                            }
                                            aria-describedby={
                                                errors.name
                                                    ? 'name-error'
                                                    : undefined
                                            }
                                        />

                                        <InputError
                                            id="name-error"
                                            message={errors.name}
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="email">
                                            Endereço de e-mail
                                        </Label>

                                        <Input
                                            id="email"
                                            type="email"
                                            className="block w-full"
                                            defaultValue={auth.user.email}
                                            name="email"
                                            required
                                            autoComplete="username"
                                            placeholder="Endereço de e-mail"
                                            aria-invalid={
                                                errors.email ? true : undefined
                                            }
                                            aria-describedby={
                                                errors.email
                                                    ? 'email-error'
                                                    : undefined
                                            }
                                        />

                                        <InputError
                                            id="email-error"
                                            message={errors.email}
                                        />
                                    </div>

                                    {mustVerifyEmail &&
                                        auth.user.email_verified_at ===
                                            null && (
                                            <div>
                                                <p className="text-[13px] leading-[1.5] text-muted-foreground">
                                                    Seu endereço de e-mail não
                                                    foi verificado.{' '}
                                                    <Link
                                                        href={send()}
                                                        as="button"
                                                        className="rounded-sm text-primary underline decoration-primary/35 underline-offset-4 transition-colors hover:decoration-current focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                                                    >
                                                        Clique aqui para
                                                        reenviar o e-mail de
                                                        verificação.
                                                    </Link>
                                                </p>

                                                {status ===
                                                    'verification-link-sent' && (
                                                    <div className="mt-2 text-[13px] font-medium text-success-soft-foreground">
                                                        Um novo link de
                                                        verificação foi enviado
                                                        para o seu endereço de
                                                        e-mail.
                                                    </div>
                                                )}
                                            </div>
                                        )}

                                    <div className="flex items-center gap-4">
                                        <Button
                                            disabled={processing}
                                            aria-busy={processing}
                                            data-test="update-profile-button"
                                        >
                                            Salvar
                                        </Button>

                                        <Transition
                                            show={recentlySuccessful}
                                            enter="transition ease-in-out"
                                            enterFrom="opacity-0"
                                            leave="transition ease-in-out"
                                            leaveTo="opacity-0"
                                        >
                                            <p className="text-[13px] text-muted-foreground">
                                                Salvo
                                            </p>
                                        </Transition>
                                    </div>
                                </>
                            )}
                        </Form>
                    </SectionCard>

                    <DeleteUser />
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
