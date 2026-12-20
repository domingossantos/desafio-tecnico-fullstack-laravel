import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    CalendarDays,
    CheckCircle2,
    CircleAlert,
    FileCheck2,
    Info,
    Plus,
    ReceiptText,
    Save,
    Send,
    Trash2,
    UserRound,
    Wallet,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { FlashMessage } from '@/components/flash-message';
import InputError from '@/components/input-error';
import { MoneyText } from '@/components/money-text';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StepIndicator } from '@/components/step-indicator';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import {
    brDateToIso,
    buildExpensePayload,
    calculateTotalCents,
    formatCpfInput,
    formatCurrencyInput,
    formatDateInput,
    getExpenseErrorKeys,
    hasErrorsInValidationScope,
    IDENTIFICATION_FIELDS,
    isExpenseRowEmpty,
    isoToBrDate,
    labelForOption,
    normalizeWizardStep,
    resolveActionError,
    validateExpenseRow,
    validateIdentification,
    withWizardStep,
} from '@/lib/reimbursement';
import type {
    ExpenseFormRow,
    IdentificationErrors,
    IdentificationFormData,
} from '@/lib/reimbursement';
import {
    create as createRoute,
    edit as editRoute,
    index as indexRoute,
    store as storeRoute,
    submit as submitRoute,
    update as updateRoute,
} from '@/routes/reimbursement-requests';
import type { BreadcrumbItem } from '@/types';
import type {
    ReimbursementFormPageProps,
    ReimbursementRequestDraft,
} from '@/types/reimbursement';

type FormData = IdentificationFormData & {
    expenses: ExpenseFormRow[];
};

type ClientErrors = Record<string, string>;

const steps = [
    {
        label: 'Identificação',
        description: 'Dados do solicitante',
    },
    {
        label: 'Despesas',
        description: 'Itens do reembolso',
    },
    {
        label: 'Revisão',
        description: 'Confira e envie',
    },
];

function RequiredMark() {
    return (
        <span aria-hidden="true" className="text-destructive">
            *
        </span>
    );
}

let expenseKeySequence = 0;

function newExpenseKey(): string {
    expenseKeySequence += 1;

    return `expense-new-${expenseKeySequence}`;
}

function emptyExpenseRow(key?: string): ExpenseFormRow {
    return {
        key: key ?? newExpenseKey(),
        category: '',
        description: '',
        spent_on: '',
        amount: '',
        receipt_number: '',
        notes: '',
    };
}

function initialExpenseRows(
    request: ReimbursementRequestDraft | null,
): ExpenseFormRow[] {
    if (request && request.expenses.length > 0) {
        return request.expenses.map((expense, index) => ({
            key: expense.uuid ?? `expense-${index}`,
            category: expense.category,
            description: expense.description,
            spent_on: isoToBrDate(expense.spent_on),
            amount: formatCurrencyInput(expense.amount),
            receipt_number: expense.receipt_number,
            notes: expense.notes ?? '',
        }));
    }

    return [emptyExpenseRow('expense-initial-0')];
}

export default function ReimbursementRequestForm({
    mode,
    request,
    defaults,
    categoryOptions,
    amountLimitLabel,
    step,
}: ReimbursementFormPageProps) {
    const isEdit = mode === 'edit' && request !== null;
    const [currentStep, setCurrentStep] = useState(
        () => normalizeWizardStep(step) - 1,
    );
    const [clientErrors, setClientErrors] = useState<ClientErrors>({});
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [chainedSubmitting, setChainedSubmitting] = useState(false);
    const [savingMode, setSavingMode] = useState<'manual' | 'advance' | null>(
        null,
    );
    const [actionError, setActionError] = useState<string | null>(null);
    const stepFocusRef = useRef<HTMLDivElement>(null);
    const didMountRef = useRef(false);
    const datePickerRefs = useRef<Record<string, HTMLInputElement | null>>({});

    const form = useForm<FormData>(() => ({
        requester_name:
            request?.requester_name ?? defaults.requester_name ?? '',
        cpf: formatCpfInput(request?.cpf ?? ''),
        email: request?.email ?? defaults.email ?? '',
        department: request?.department ?? '',
        justification: request?.justification ?? '',
        expenses: initialExpenseRows(request),
    }));
    const processing = form.processing || chainedSubmitting;
    const serverErrors = form.errors as Record<string, string | undefined>;

    const nonEmptyRows = useMemo(
        () => form.data.expenses.filter((row) => !isExpenseRowEmpty(row)),
        [form.data.expenses],
    );

    const totalCents = useMemo(
        () => calculateTotalCents(form.data.expenses),
        [form.data.expenses],
    );

    useEffect(() => {
        if (!didMountRef.current) {
            didMountRef.current = true;

            return;
        }

        stepFocusRef.current?.focus();
    }, [currentStep]);

    const clearErrorKey = (key: string) => {
        setClientErrors((previous) => {
            if (!(key in previous)) {
                return previous;
            }

            const next = { ...previous };
            delete next[key];

            return next;
        });

        form.clearErrors(key as never);
    };

    const clearExpenseErrorsForRow = (key: string) => {
        setClientErrors((previous) => {
            const next: ClientErrors = {};
            const prefix = `expenses.${key}.`;

            Object.entries(previous).forEach(([errorKey, message]) => {
                if (!errorKey.startsWith(prefix) && errorKey !== 'expenses') {
                    next[errorKey] = message;
                }
            });

            return next;
        });
    };

    const clearServerExpenseErrors = () => {
        const expenseKeys = getExpenseErrorKeys(
            form.errors as Record<string, unknown>,
        );

        if (expenseKeys.length === 0) {
            return;
        }

        (form.clearErrors as unknown as (...fields: string[]) => void)(
            ...expenseKeys,
        );
    };

    const clearGeneralServerErrors = () => {
        const generalKeys = Object.keys(
            form.errors as Record<string, string | undefined>,
        ).filter((key) => key === 'status' || key === 'message');

        if (generalKeys.length === 0) {
            return;
        }

        (form.clearErrors as unknown as (...fields: string[]) => void)(
            ...generalKeys,
        );
    };

    const clearActionFeedback = () => {
        setActionError(null);
        clearGeneralServerErrors();
    };

    const updateField = (
        field: keyof IdentificationFormData,
        value: string,
    ) => {
        clearActionFeedback();
        form.setData((previous) => ({ ...previous, [field]: value }));
        clearErrorKey(field);
    };

    const updateExpenseField = (
        key: string,
        field: keyof Omit<ExpenseFormRow, 'key'>,
        value: string,
    ) => {
        clearActionFeedback();

        const row = form.data.expenses.find((item) => item.key === key);
        const nextRow = row ? { ...row, [field]: value } : null;
        const membershipChanges =
            row !== undefined &&
            nextRow !== null &&
            isExpenseRowEmpty(row) !== isExpenseRowEmpty(nextRow);
        const index = nonEmptyRows.findIndex((item) => item.key === key);

        form.setData((previous) => ({
            ...previous,
            expenses: previous.expenses.map((item) =>
                item.key === key ? { ...item, [field]: value } : item,
            ),
        }));

        clearErrorKey(`expenses.${key}.${field}`);

        if (membershipChanges) {
            clearServerExpenseErrors();
            clearExpenseErrorsForRow(key);
        } else if (index >= 0) {
            form.clearErrors(`expenses.${index}.${field}` as never);
        }
    };

    const addExpense = () => {
        if (processing) {
            return;
        }

        clearActionFeedback();
        clearServerExpenseErrors();
        form.setData((previous) => ({
            ...previous,
            expenses: [...previous.expenses, emptyExpenseRow()],
        }));
        setClientErrors((previous) => {
            if (!('expenses' in previous)) {
                return previous;
            }

            const next = { ...previous };
            delete next.expenses;

            return next;
        });
    };

    const removeExpense = (key: string) => {
        if (processing) {
            return;
        }

        clearActionFeedback();
        clearServerExpenseErrors();
        form.setData((previous) => ({
            ...previous,
            expenses: previous.expenses.filter((row) => row.key !== key),
        }));
        clearExpenseErrorsForRow(key);
    };

    const runValidation = (
        scope: 'identification' | 'expenses' | 'all',
        requireAtLeastOneExpense: boolean,
    ): { valid: boolean; errors: ClientErrors } => {
        const next = { ...clientErrors };

        if (scope === 'identification' || scope === 'all') {
            IDENTIFICATION_FIELDS.forEach((field) => {
                delete next[field];
            });

            const identificationErrors: IdentificationErrors =
                validateIdentification({
                    requester_name: form.data.requester_name,
                    cpf: form.data.cpf,
                    email: form.data.email,
                    department: form.data.department,
                    justification: form.data.justification,
                });

            Object.entries(identificationErrors).forEach(([key, message]) => {
                if (message) {
                    next[key] = message;
                }
            });
        }

        if (scope === 'expenses' || scope === 'all') {
            Object.keys(next).forEach((key) => {
                if (key === 'expenses' || key.startsWith('expenses.')) {
                    delete next[key];
                }
            });

            const rows = form.data.expenses.filter(
                (row) => !isExpenseRowEmpty(row),
            );

            if (requireAtLeastOneExpense && rows.length === 0) {
                next.expenses =
                    'Adicione pelo menos uma despesa para continuar.';
            }

            rows.forEach((row) => {
                const { errors } = validateExpenseRow(row);

                Object.entries(errors).forEach(([field, message]) => {
                    if (message) {
                        next[`expenses.${row.key}.${field}`] = message;
                    }
                });
            });
        }

        setClientErrors(next);

        const valid =
            !hasErrorsInValidationScope(next, scope) &&
            !hasErrorsInValidationScope(serverErrors, scope);

        return {
            valid,
            errors: next,
        };
    };

    const fieldError = (
        field: keyof IdentificationFormData,
    ): string | undefined =>
        clientErrors[field] ?? serverErrors[field] ?? undefined;

    const expenseFieldError = (
        key: string,
        field: keyof Omit<ExpenseFormRow, 'key'>,
    ): string | undefined => {
        const clientError = clientErrors[`expenses.${key}.${field}`];

        if (clientError) {
            return clientError;
        }

        const index = nonEmptyRows.findIndex((row) => row.key === key);

        if (index < 0) {
            return undefined;
        }

        return serverErrors[`expenses.${index}.${field}`] ?? undefined;
    };

    const expensesGlobalError =
        clientErrors.expenses ?? serverErrors.expenses ?? undefined;

    const applyStep = (stepIndex: number) => {
        const clampedStep = Math.min(steps.length - 1, Math.max(0, stepIndex));

        setCurrentStep(clampedStep);

        if (typeof window !== 'undefined') {
            const nextUrl = withWizardStep(
                window.location.href,
                clampedStep + 1,
            );
            window.history.replaceState(window.history.state, '', nextUrl);
        }
    };

    const scrollAndJumpToErrors = (
        errors: ClientErrors | Record<string, string>,
    ) => {
        const keys = Object.keys(errors);

        if (
            keys.some(
                (key) => key === 'expenses' || key.startsWith('expenses.'),
            )
        ) {
            applyStep(1);
        } else if (
            keys.some((key) =>
                (IDENTIFICATION_FIELDS as readonly string[]).includes(key),
            )
        ) {
            applyStep(0);
        }
    };

    const handleServerErrors = (errors: Record<string, string>) => {
        setActionError(resolveActionError(errors));
        scrollAndJumpToErrors(errors);
    };

    const goToStep = (targetStep: number) => {
        if (processing) {
            return;
        }

        clearActionFeedback();
        applyStep(targetStep);
    };

    const persistDraft = (
        targetStep: number,
        intent: 'manual' | 'advance',
        onSuccessAction?: () => void,
    ) => {
        const payload = { ...buildPayload(), step: targetStep };

        setSavingMode(intent);
        form.transform(() => payload);

        const options = {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                onSuccessAction?.();
            },
            onError: (errors: Record<string, string>) => {
                handleServerErrors(errors);
            },
            onFinish: () => {
                setSavingMode(null);
            },
        };

        if (isEdit && request) {
            form.put(updateRoute.url(request.uuid), options);
        } else {
            form.post(storeRoute.url(), options);
        }
    };

    const handleAdvance = () => {
        if (processing) {
            return;
        }

        clearActionFeedback();

        if (currentStep === 0) {
            const result = runValidation('identification', false);

            if (!result.valid) {
                return;
            }

            persistDraft(2, 'advance', () => applyStep(1));

            return;
        }

        if (currentStep === 1) {
            const result = runValidation('expenses', true);

            if (!result.valid) {
                return;
            }

            persistDraft(3, 'advance', () => applyStep(2));
        }
    };

    const handleBack = () => {
        if (processing) {
            return;
        }

        clearActionFeedback();
        applyStep(Math.max(0, currentStep - 1));
    };

    const openDatePicker = (key: string) => {
        const input = datePickerRefs.current[key];

        if (!input) {
            return;
        }

        if (typeof input.showPicker === 'function') {
            try {
                input.showPicker();

                return;
            } catch {
                // Fallback para navegadores que bloqueiam showPicker.
            }
        }

        input.focus();
        input.click();
    };

    const buildPayload = () => ({
        requester_name: form.data.requester_name.trim(),
        cpf: form.data.cpf.trim(),
        email: form.data.email.trim(),
        department: form.data.department.trim(),
        justification: form.data.justification.trim(),
        expenses: buildExpensePayload(form.data.expenses),
    });

    const handleSaveDraft = () => {
        if (processing) {
            return;
        }

        clearActionFeedback();

        const validation = runValidation('all', false);

        if (!validation.valid) {
            scrollAndJumpToErrors(validation.errors);

            return;
        }

        persistDraft(currentStep + 1, 'manual');
    };

    const handleSubmit = () => {
        if (processing) {
            return;
        }

        clearActionFeedback();

        const validation = runValidation('all', true);

        if (!validation.valid) {
            setConfirmOpen(false);
            scrollAndJumpToErrors(validation.errors);

            return;
        }

        const payload = buildPayload();
        const onError = (errors: Record<string, string>) => {
            handleServerErrors(errors);
        };

        setConfirmOpen(false);

        if (isEdit && request) {
            form.transform(() => payload);
            form.post(submitRoute.url(request.uuid), {
                preserveScroll: true,
                onError,
            });

            return;
        }

        form.transform(() => payload);
        form.post(storeRoute.url(), {
            preserveScroll: true,
            onError,
            onSuccess: (page) => {
                const draft = (
                    page.props as {
                        request?: ReimbursementRequestDraft | null;
                    }
                ).request;

                if (!draft?.uuid) {
                    return;
                }

                setChainedSubmitting(true);

                form.transform(() => payload);
                form.post(submitRoute.url(draft.uuid), {
                    preserveScroll: true,
                    onError: (errors: Record<string, string>) => {
                        setChainedSubmitting(false);
                        handleServerErrors(errors);
                    },
                    onFinish: () => {
                        setChainedSubmitting(false);
                    },
                });
            },
        });
    };

    const pageTitle = isEdit ? 'Editar rascunho' : 'Nova solicitação';
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Solicitações',
            href: indexRoute(),
        },
        {
            title: pageTitle,
            href: isEdit && request ? editRoute(request.uuid) : createRoute(),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={pageTitle} />

            <PageHeader
                eyebrow={
                    isEdit ? 'Solicitação em rascunho' : 'Nova solicitação'
                }
                title={pageTitle}
                description="Preencha as três etapas para revisar e enviar sua solicitação de reembolso."
                back={{
                    href: indexRoute.url(),
                    label: 'Voltar para solicitações',
                }}
            />

            <FlashMessage />

            {processing && (
                <p className="sr-only" role="status" aria-live="polite">
                    {chainedSubmitting ||
                    (savingMode === null && currentStep === 2)
                        ? 'Enviando solicitação...'
                        : savingMode === 'advance'
                          ? 'Salvando rascunho e avançando de etapa...'
                          : 'Salvando rascunho...'}
                </p>
            )}

            {actionError && (
                <div className="mb-5">
                    <Alert variant="destructive" role="alert">
                        <CircleAlert aria-hidden="true" />
                        <AlertTitle>
                            Não foi possível concluir a ação
                        </AlertTitle>
                        <AlertDescription>{actionError}</AlertDescription>
                    </Alert>
                </div>
            )}

            <div className="space-y-5">
                <SectionCard contentClassName="px-5 py-5 md:px-[22px]">
                    <div className="hidden sm:block">
                        <StepIndicator
                            steps={steps}
                            current={currentStep + 1}
                        />
                    </div>
                    <div className="sm:hidden">
                        <StepIndicator
                            steps={steps}
                            current={currentStep + 1}
                            variant="compact"
                        />
                    </div>
                    <div
                        ref={stepFocusRef}
                        tabIndex={-1}
                        className="sr-only"
                        aria-live="polite"
                    >
                        Etapa {currentStep + 1} de {steps.length}:{' '}
                        {steps[currentStep].label}
                    </div>
                    <p className="mt-4 text-right text-[12px] text-muted-foreground">
                        <RequiredMark /> Campos obrigatórios
                    </p>
                </SectionCard>

                <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_320px] lg:items-start">
                    <div className="min-w-0 space-y-5">
                        {currentStep === 0 && (
                            <SectionCard
                                title="Identificação"
                                description="Informe os dados do solicitante do reembolso."
                                icon={UserRound}
                            >
                                <div className="grid items-start gap-4 sm:grid-cols-2">
                                    <div className="grid gap-1.5 sm:col-span-2">
                                        <Label htmlFor="requester_name">
                                            Nome do solicitante <RequiredMark />
                                        </Label>
                                        <Input
                                            id="requester_name"
                                            name="requester_name"
                                            value={form.data.requester_name}
                                            onChange={(event) =>
                                                updateField(
                                                    'requester_name',
                                                    event.target.value,
                                                )
                                            }
                                            autoComplete="name"
                                            maxLength={255}
                                            required
                                            aria-invalid={
                                                fieldError('requester_name')
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                fieldError('requester_name')
                                                    ? 'requester-name-error'
                                                    : undefined
                                            }
                                        />
                                        <InputError
                                            id="requester-name-error"
                                            message={fieldError(
                                                'requester_name',
                                            )}
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="cpf">
                                            CPF <RequiredMark />
                                        </Label>
                                        <Input
                                            id="cpf"
                                            name="cpf"
                                            value={form.data.cpf}
                                            onChange={(event) =>
                                                updateField(
                                                    'cpf',
                                                    formatCpfInput(
                                                        event.target.value,
                                                    ),
                                                )
                                            }
                                            maxLength={14}
                                            inputMode="numeric"
                                            autoComplete="off"
                                            autoCorrect="off"
                                            spellCheck={false}
                                            placeholder="000.000.000-00"
                                            required
                                            aria-invalid={
                                                fieldError('cpf')
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                fieldError('cpf')
                                                    ? 'cpf-error'
                                                    : 'cpf-hint'
                                            }
                                        />
                                        <p
                                            id="cpf-hint"
                                            className="text-xs text-muted-foreground"
                                        >
                                            Informe no formato 000.000.000-00. O
                                            CPF é usado apenas para
                                            identificação da solicitação.
                                        </p>
                                        <InputError
                                            id="cpf-error"
                                            message={fieldError('cpf')}
                                        />
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="email">
                                            E-mail <RequiredMark />
                                        </Label>
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            value={form.data.email}
                                            onChange={(event) =>
                                                updateField(
                                                    'email',
                                                    event.target.value,
                                                )
                                            }
                                            autoComplete="email"
                                            maxLength={255}
                                            required
                                            aria-invalid={
                                                fieldError('email')
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                fieldError('email')
                                                    ? 'email-error'
                                                    : undefined
                                            }
                                        />
                                        <InputError
                                            id="email-error"
                                            message={fieldError('email')}
                                        />
                                    </div>

                                    <div className="grid gap-1.5 sm:col-span-2">
                                        <Label htmlFor="department">
                                            Departamento <RequiredMark />
                                        </Label>
                                        <Input
                                            id="department"
                                            name="department"
                                            value={form.data.department}
                                            onChange={(event) =>
                                                updateField(
                                                    'department',
                                                    event.target.value,
                                                )
                                            }
                                            autoComplete="organization"
                                            maxLength={255}
                                            required
                                            aria-invalid={
                                                fieldError('department')
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                fieldError('department')
                                                    ? 'department-error'
                                                    : undefined
                                            }
                                        />
                                        <InputError
                                            id="department-error"
                                            message={fieldError('department')}
                                        />
                                    </div>

                                    <div className="grid gap-1.5 sm:col-span-2">
                                        <Label htmlFor="justification">
                                            Justificativa <RequiredMark />
                                        </Label>
                                        <Textarea
                                            id="justification"
                                            name="justification"
                                            value={form.data.justification}
                                            onChange={(event) =>
                                                updateField(
                                                    'justification',
                                                    event.target.value,
                                                )
                                            }
                                            maxLength={2000}
                                            required
                                            placeholder="Descreva o motivo das despesas"
                                            aria-invalid={
                                                fieldError('justification')
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                fieldError('justification')
                                                    ? 'justification-error'
                                                    : undefined
                                            }
                                        />
                                        <InputError
                                            id="justification-error"
                                            message={fieldError(
                                                'justification',
                                            )}
                                        />
                                    </div>
                                </div>

                                <div className="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-5 max-sm:flex-col max-sm:items-stretch">
                                    {processing ? (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            disabled
                                            className="max-sm:w-full"
                                        >
                                            <ArrowLeft aria-hidden="true" />
                                            Cancelar
                                        </Button>
                                    ) : (
                                        <Button
                                            asChild
                                            variant="ghost"
                                            className="max-sm:w-full"
                                        >
                                            <Link href={indexRoute.url()}>
                                                <ArrowLeft aria-hidden="true" />
                                                Cancelar
                                            </Link>
                                        </Button>
                                    )}

                                    <div className="flex flex-wrap items-center gap-2 max-sm:flex-col max-sm:items-stretch">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={handleSaveDraft}
                                            disabled={processing}
                                            aria-busy={processing}
                                        >
                                            {processing &&
                                            savingMode !== 'advance' ? (
                                                <Spinner />
                                            ) : (
                                                <Save aria-hidden="true" />
                                            )}
                                            Salvar rascunho
                                        </Button>
                                        <Button
                                            type="button"
                                            onClick={handleAdvance}
                                            disabled={processing}
                                            aria-busy={processing}
                                            className="max-sm:w-full"
                                        >
                                            {processing &&
                                            savingMode === 'advance' ? (
                                                <>
                                                    <Spinner />
                                                    Salvando...
                                                </>
                                            ) : (
                                                <>
                                                    Avançar
                                                    <ArrowRight aria-hidden="true" />
                                                </>
                                            )}
                                        </Button>
                                    </div>
                                </div>
                            </SectionCard>
                        )}

                        {currentStep === 1 && (
                            <SectionCard
                                title="Despesas"
                                description="Adicione, edite ou remova as despesas do reembolso."
                                icon={ReceiptText}
                                action={
                                    <span className="text-[12.5px] font-medium text-muted-foreground">
                                        {nonEmptyRows.length}{' '}
                                        {nonEmptyRows.length === 1
                                            ? 'despesa'
                                            : 'despesas'}
                                    </span>
                                }
                                footer={
                                    <>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={handleBack}
                                            disabled={processing}
                                        >
                                            <ArrowLeft aria-hidden="true" />
                                            Voltar
                                        </Button>
                                        <div className="flex flex-wrap items-center gap-2 max-sm:w-full max-sm:flex-col">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={handleSaveDraft}
                                                disabled={processing}
                                                aria-busy={processing}
                                                className="max-sm:w-full"
                                            >
                                                {processing &&
                                                savingMode !== 'advance' ? (
                                                    <Spinner />
                                                ) : (
                                                    <Save aria-hidden="true" />
                                                )}
                                                Salvar rascunho
                                            </Button>
                                            <Button
                                                type="button"
                                                onClick={handleAdvance}
                                                disabled={processing}
                                                aria-busy={processing}
                                                className="max-sm:w-full"
                                            >
                                                {processing &&
                                                savingMode === 'advance' ? (
                                                    <>
                                                        <Spinner />
                                                        Salvando...
                                                    </>
                                                ) : (
                                                    <>
                                                        Revisar
                                                        <ArrowRight aria-hidden="true" />
                                                    </>
                                                )}
                                            </Button>
                                        </div>
                                    </>
                                }
                            >
                                <div className="space-y-4">
                                    {expensesGlobalError && (
                                        <Alert
                                            variant="destructive"
                                            role="alert"
                                        >
                                            <CircleAlert aria-hidden="true" />
                                            <AlertTitle>
                                                Verifique as despesas
                                            </AlertTitle>
                                            <AlertDescription>
                                                {expensesGlobalError}
                                            </AlertDescription>
                                        </Alert>
                                    )}

                                    {form.data.expenses.length === 0 ? (
                                        <div className="rounded-xl border border-dashed border-input p-6 text-center">
                                            <ReceiptText
                                                className="mx-auto size-6 text-muted-foreground"
                                                aria-hidden="true"
                                            />
                                            <p className="mt-2 text-sm font-semibold text-foreground">
                                                Nenhuma despesa adicionada
                                            </p>
                                            <p className="mt-1 text-[12.5px] text-muted-foreground">
                                                Adicione ao menos uma despesa
                                                para enviar a solicitação.
                                            </p>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={addExpense}
                                                disabled={processing}
                                                className="mt-4"
                                            >
                                                <Plus aria-hidden="true" />
                                                Adicionar despesa
                                            </Button>
                                        </div>
                                    ) : (
                                        <ul className="space-y-4">
                                            {form.data.expenses.map(
                                                (expense, index) => {
                                                    const categoryError =
                                                        expenseFieldError(
                                                            expense.key,
                                                            'category',
                                                        );
                                                    const descriptionError =
                                                        expenseFieldError(
                                                            expense.key,
                                                            'description',
                                                        );
                                                    const spentOnError =
                                                        expenseFieldError(
                                                            expense.key,
                                                            'spent_on',
                                                        );
                                                    const amountError =
                                                        expenseFieldError(
                                                            expense.key,
                                                            'amount',
                                                        );
                                                    const receiptError =
                                                        expenseFieldError(
                                                            expense.key,
                                                            'receipt_number',
                                                        );
                                                    const notesError =
                                                        expenseFieldError(
                                                            expense.key,
                                                            'notes',
                                                        );

                                                    return (
                                                        <li key={expense.key}>
                                                            <fieldset className="rounded-xl border border-border bg-background/40 p-4">
                                                                <legend className="sr-only">
                                                                    Despesa{' '}
                                                                    {index + 1}
                                                                </legend>
                                                                <div className="mb-4 flex items-center justify-between gap-3">
                                                                    <h3 className="text-sm font-semibold text-foreground">
                                                                        Despesa{' '}
                                                                        {index +
                                                                            1}
                                                                    </h3>
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="sm"
                                                                        onClick={() =>
                                                                            removeExpense(
                                                                                expense.key,
                                                                            )
                                                                        }
                                                                        disabled={
                                                                            processing
                                                                        }
                                                                        aria-label={`Remover despesa ${index + 1}`}
                                                                    >
                                                                        <Trash2 aria-hidden="true" />
                                                                        Remover
                                                                    </Button>
                                                                </div>

                                                                <div className="grid items-start gap-4 sm:grid-cols-2">
                                                                    <div className="grid gap-1.5">
                                                                        <Label
                                                                            htmlFor={`expense-${expense.key}-category`}
                                                                        >
                                                                            Categoria{' '}
                                                                            <RequiredMark />
                                                                        </Label>
                                                                        <Select
                                                                            value={
                                                                                expense.category
                                                                            }
                                                                            onValueChange={(
                                                                                value,
                                                                            ) =>
                                                                                updateExpenseField(
                                                                                    expense.key,
                                                                                    'category',
                                                                                    value,
                                                                                )
                                                                            }
                                                                        >
                                                                            <SelectTrigger
                                                                                id={`expense-${expense.key}-category`}
                                                                                className="w-full"
                                                                                aria-invalid={
                                                                                    categoryError
                                                                                        ? true
                                                                                        : undefined
                                                                                }
                                                                                aria-describedby={
                                                                                    categoryError
                                                                                        ? `expense-${expense.key}-category-error`
                                                                                        : undefined
                                                                                }
                                                                            >
                                                                                <SelectValue placeholder="Selecione a categoria" />
                                                                            </SelectTrigger>
                                                                            <SelectContent>
                                                                                {categoryOptions.map(
                                                                                    (
                                                                                        option,
                                                                                    ) => (
                                                                                        <SelectItem
                                                                                            key={
                                                                                                option.value
                                                                                            }
                                                                                            value={
                                                                                                option.value
                                                                                            }
                                                                                        >
                                                                                            {
                                                                                                option.label
                                                                                            }
                                                                                        </SelectItem>
                                                                                    ),
                                                                                )}
                                                                            </SelectContent>
                                                                        </Select>
                                                                        <InputError
                                                                            id={`expense-${expense.key}-category-error`}
                                                                            message={
                                                                                categoryError
                                                                            }
                                                                        />
                                                                    </div>

                                                                    <div className="grid gap-1.5">
                                                                        <Label
                                                                            htmlFor={`expense-${expense.key}-spent-on`}
                                                                        >
                                                                            Data
                                                                            da
                                                                            despesa{' '}
                                                                            <RequiredMark />
                                                                        </Label>
                                                                        <div className="relative">
                                                                            <Input
                                                                                id={`expense-${expense.key}-spent-on`}
                                                                                type="text"
                                                                                name={`expenses[${index}][spent_on]`}
                                                                                value={
                                                                                    expense.spent_on
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) =>
                                                                                    updateExpenseField(
                                                                                        expense.key,
                                                                                        'spent_on',
                                                                                        formatDateInput(
                                                                                            event
                                                                                                .target
                                                                                                .value,
                                                                                        ),
                                                                                    )
                                                                                }
                                                                                inputMode="numeric"
                                                                                autoComplete="off"
                                                                                placeholder="dd/mm/aaaa"
                                                                                maxLength={
                                                                                    10
                                                                                }
                                                                                className="pr-12"
                                                                                required
                                                                                aria-invalid={
                                                                                    spentOnError
                                                                                        ? true
                                                                                        : undefined
                                                                                }
                                                                                aria-describedby={
                                                                                    spentOnError
                                                                                        ? `expense-${expense.key}-spent-on-error`
                                                                                        : undefined
                                                                                }
                                                                            />
                                                                            <input
                                                                                ref={(
                                                                                    element,
                                                                                ) => {
                                                                                    datePickerRefs.current[
                                                                                        expense.key
                                                                                    ] =
                                                                                        element;
                                                                                }}
                                                                                type="date"
                                                                                tabIndex={
                                                                                    -1
                                                                                }
                                                                                aria-hidden="true"
                                                                                className="sr-only"
                                                                                value={
                                                                                    brDateToIso(
                                                                                        expense.spent_on,
                                                                                    ) ??
                                                                                    ''
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) =>
                                                                                    updateExpenseField(
                                                                                        expense.key,
                                                                                        'spent_on',
                                                                                        isoToBrDate(
                                                                                            event
                                                                                                .target
                                                                                                .value,
                                                                                        ),
                                                                                    )
                                                                                }
                                                                                disabled={
                                                                                    processing
                                                                                }
                                                                            />
                                                                            <Button
                                                                                type="button"
                                                                                variant="ghost"
                                                                                size="icon"
                                                                                onClick={() =>
                                                                                    openDatePicker(
                                                                                        expense.key,
                                                                                    )
                                                                                }
                                                                                disabled={
                                                                                    processing
                                                                                }
                                                                                aria-label="Selecionar data"
                                                                                className="absolute top-1/2 right-0.5 -translate-y-1/2 text-muted-foreground"
                                                                            >
                                                                                <CalendarDays aria-hidden="true" />
                                                                            </Button>
                                                                        </div>
                                                                        <InputError
                                                                            id={`expense-${expense.key}-spent-on-error`}
                                                                            message={
                                                                                spentOnError
                                                                            }
                                                                        />
                                                                    </div>

                                                                    <div className="grid gap-1.5 sm:col-span-2">
                                                                        <Label
                                                                            htmlFor={`expense-${expense.key}-description`}
                                                                        >
                                                                            Descrição{' '}
                                                                            <RequiredMark />
                                                                        </Label>
                                                                        <Input
                                                                            id={`expense-${expense.key}-description`}
                                                                            name={`expenses[${index}][description]`}
                                                                            value={
                                                                                expense.description
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                updateExpenseField(
                                                                                    expense.key,
                                                                                    'description',
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                                )
                                                                            }
                                                                            maxLength={
                                                                                255
                                                                            }
                                                                            required
                                                                            aria-invalid={
                                                                                descriptionError
                                                                                    ? true
                                                                                    : undefined
                                                                            }
                                                                            aria-describedby={
                                                                                descriptionError
                                                                                    ? `expense-${expense.key}-description-error`
                                                                                    : undefined
                                                                            }
                                                                        />
                                                                        <InputError
                                                                            id={`expense-${expense.key}-description-error`}
                                                                            message={
                                                                                descriptionError
                                                                            }
                                                                        />
                                                                    </div>

                                                                    <div className="grid gap-1.5">
                                                                        <Label
                                                                            htmlFor={`expense-${expense.key}-amount`}
                                                                        >
                                                                            Valor{' '}
                                                                            <RequiredMark />
                                                                        </Label>
                                                                        <div className="relative">
                                                                            <span
                                                                                aria-hidden="true"
                                                                                className="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center pl-[13px] text-sm font-medium text-muted-foreground"
                                                                            >
                                                                                R$
                                                                            </span>
                                                                            <Input
                                                                                id={`expense-${expense.key}-amount`}
                                                                                name={`expenses[${index}][amount]`}
                                                                                value={
                                                                                    expense.amount
                                                                                }
                                                                                onChange={(
                                                                                    event,
                                                                                ) =>
                                                                                    updateExpenseField(
                                                                                        expense.key,
                                                                                        'amount',
                                                                                        formatCurrencyInput(
                                                                                            event
                                                                                                .target
                                                                                                .value,
                                                                                        ),
                                                                                    )
                                                                                }
                                                                                inputMode="numeric"
                                                                                autoComplete="off"
                                                                                placeholder="0,00"
                                                                                maxLength={
                                                                                    16
                                                                                }
                                                                                className="pl-10"
                                                                                required
                                                                                aria-invalid={
                                                                                    amountError
                                                                                        ? true
                                                                                        : undefined
                                                                                }
                                                                                aria-describedby={
                                                                                    amountError
                                                                                        ? `expense-${expense.key}-amount-error`
                                                                                        : undefined
                                                                                }
                                                                            />
                                                                        </div>
                                                                        <InputError
                                                                            id={`expense-${expense.key}-amount-error`}
                                                                            message={
                                                                                amountError
                                                                            }
                                                                        />
                                                                    </div>

                                                                    <div className="grid gap-1.5">
                                                                        <Label
                                                                            htmlFor={`expense-${expense.key}-receipt`}
                                                                        >
                                                                            Número
                                                                            do
                                                                            comprovante{' '}
                                                                            <RequiredMark />
                                                                        </Label>
                                                                        <Input
                                                                            id={`expense-${expense.key}-receipt`}
                                                                            name={`expenses[${index}][receipt_number]`}
                                                                            value={
                                                                                expense.receipt_number
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                updateExpenseField(
                                                                                    expense.key,
                                                                                    'receipt_number',
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                                )
                                                                            }
                                                                            maxLength={
                                                                                255
                                                                            }
                                                                            autoComplete="off"
                                                                            autoCorrect="off"
                                                                            spellCheck={
                                                                                false
                                                                            }
                                                                            required
                                                                            aria-invalid={
                                                                                receiptError
                                                                                    ? true
                                                                                    : undefined
                                                                            }
                                                                            aria-describedby={
                                                                                receiptError
                                                                                    ? `expense-${expense.key}-receipt-error`
                                                                                    : undefined
                                                                            }
                                                                        />
                                                                        <InputError
                                                                            id={`expense-${expense.key}-receipt-error`}
                                                                            message={
                                                                                receiptError
                                                                            }
                                                                        />
                                                                    </div>

                                                                    <div className="grid gap-1.5 sm:col-span-2">
                                                                        <Label
                                                                            htmlFor={`expense-${expense.key}-notes`}
                                                                        >
                                                                            Observações{' '}
                                                                            <span className="text-xs font-normal text-muted-foreground">
                                                                                (opcional)
                                                                            </span>
                                                                        </Label>
                                                                        <Textarea
                                                                            id={`expense-${expense.key}-notes`}
                                                                            name={`expenses[${index}][notes]`}
                                                                            value={
                                                                                expense.notes
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                updateExpenseField(
                                                                                    expense.key,
                                                                                    'notes',
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                                )
                                                                            }
                                                                            maxLength={
                                                                                1000
                                                                            }
                                                                            className="min-h-[70px]"
                                                                            aria-invalid={
                                                                                notesError
                                                                                    ? true
                                                                                    : undefined
                                                                            }
                                                                            aria-describedby={
                                                                                notesError
                                                                                    ? `expense-${expense.key}-notes-error`
                                                                                    : undefined
                                                                            }
                                                                        />
                                                                        <InputError
                                                                            id={`expense-${expense.key}-notes-error`}
                                                                            message={
                                                                                notesError
                                                                            }
                                                                        />
                                                                    </div>
                                                                </div>
                                                            </fieldset>
                                                        </li>
                                                    );
                                                },
                                            )}
                                        </ul>
                                    )}

                                    {form.data.expenses.length > 0 && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={addExpense}
                                            disabled={processing}
                                            className="w-full border-dashed"
                                        >
                                            <Plus aria-hidden="true" />
                                            Adicionar outra despesa
                                        </Button>
                                    )}
                                </div>
                            </SectionCard>
                        )}

                        {currentStep === 2 && (
                            <div className="space-y-5">
                                <SectionCard
                                    title="Identificação"
                                    description="Confira os dados do solicitante."
                                    icon={UserRound}
                                    action={
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => goToStep(0)}
                                            disabled={processing}
                                            aria-label="Editar identificação"
                                        >
                                            Editar
                                        </Button>
                                    }
                                >
                                    <dl className="grid gap-4 text-[13px] sm:grid-cols-2">
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Nome do solicitante
                                            </dt>
                                            <dd className="mt-0.5 font-medium break-words text-foreground">
                                                {form.data.requester_name}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                CPF
                                            </dt>
                                            <dd className="mt-0.5 font-medium text-foreground tabular-nums">
                                                {form.data.cpf}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                E-mail
                                            </dt>
                                            <dd className="mt-0.5 font-medium break-all text-foreground">
                                                {form.data.email}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-muted-foreground">
                                                Departamento
                                            </dt>
                                            <dd className="mt-0.5 font-medium break-words text-foreground">
                                                {form.data.department}
                                            </dd>
                                        </div>
                                        <div className="sm:col-span-2">
                                            <dt className="text-muted-foreground">
                                                Justificativa
                                            </dt>
                                            <dd className="mt-0.5 font-medium break-words whitespace-pre-wrap text-foreground">
                                                {form.data.justification}
                                            </dd>
                                        </div>
                                    </dl>
                                </SectionCard>

                                <SectionCard
                                    title="Despesas"
                                    description={`${nonEmptyRows.length} ${nonEmptyRows.length === 1 ? 'despesa informada' : 'despesas informadas'}`}
                                    icon={ReceiptText}
                                    action={
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => goToStep(1)}
                                            disabled={processing}
                                            aria-label="Editar despesas"
                                        >
                                            Editar
                                        </Button>
                                    }
                                >
                                    {nonEmptyRows.length === 0 ? (
                                        <p className="text-[13px] text-muted-foreground">
                                            Nenhuma despesa informada.
                                        </p>
                                    ) : (
                                        <ul className="space-y-3">
                                            {nonEmptyRows.map((expense) => (
                                                <li
                                                    key={expense.key}
                                                    className="rounded-xl border border-border bg-background/40 p-4"
                                                >
                                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                                        <div className="min-w-0">
                                                            <p className="text-sm font-semibold break-words text-foreground">
                                                                {
                                                                    expense.description
                                                                }
                                                            </p>
                                                            <p className="mt-1 text-[12.5px] text-muted-foreground">
                                                                {labelForOption(
                                                                    categoryOptions,
                                                                    expense.category,
                                                                )}{' '}
                                                                ·{' '}
                                                                {expense.spent_on ||
                                                                    '—'}{' '}
                                                                · Comprovante{' '}
                                                                {
                                                                    expense.receipt_number
                                                                }
                                                            </p>
                                                            {expense.notes && (
                                                                <p className="mt-1 text-[12.5px] break-words text-muted-foreground">
                                                                    Observações:{' '}
                                                                    {
                                                                        expense.notes
                                                                    }
                                                                </p>
                                                            )}
                                                        </div>
                                                        <div className="text-right">
                                                            <MoneyText
                                                                valueCents={
                                                                    validateExpenseRow(
                                                                        expense,
                                                                    )
                                                                        .amountCents ??
                                                                    0
                                                                }
                                                            />
                                                        </div>
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </SectionCard>

                                <SectionCard contentClassName="px-5 py-5 md:px-[22px]">
                                    <div className="flex flex-wrap items-center justify-between gap-3 max-sm:flex-col max-sm:items-stretch">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={handleBack}
                                            disabled={processing}
                                            className="max-sm:w-full"
                                        >
                                            <ArrowLeft aria-hidden="true" />
                                            Voltar para despesas
                                        </Button>
                                        <div className="flex flex-wrap items-center gap-2 max-sm:w-full max-sm:flex-col">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={handleSaveDraft}
                                                disabled={processing}
                                                aria-busy={processing}
                                                className="max-sm:w-full"
                                            >
                                                {processing &&
                                                savingMode === 'manual' ? (
                                                    <Spinner />
                                                ) : (
                                                    <Save aria-hidden="true" />
                                                )}
                                                Salvar rascunho
                                            </Button>
                                            <Button
                                                type="button"
                                                size="lg"
                                                onClick={() =>
                                                    setConfirmOpen(true)
                                                }
                                                disabled={processing}
                                                aria-busy={processing}
                                                className="max-sm:w-full"
                                            >
                                                {processing &&
                                                savingMode !== 'manual' ? (
                                                    <Spinner />
                                                ) : (
                                                    <Send aria-hidden="true" />
                                                )}
                                                {processing &&
                                                savingMode !== 'manual'
                                                    ? 'Enviando...'
                                                    : 'Enviar para processamento'}
                                            </Button>
                                        </div>
                                    </div>
                                </SectionCard>
                            </div>
                        )}
                    </div>

                    <aside className="space-y-5 lg:sticky lg:top-24">
                        <SectionCard
                            title="Total solicitado"
                            description="Atualizado conforme as despesas informadas."
                            icon={Wallet}
                            action={
                                <span
                                    className="inline-flex items-center gap-1 text-[11.5px] font-medium text-primary-soft-foreground"
                                    aria-hidden="true"
                                >
                                    <CheckCircle2 className="size-3.5" />
                                    ao vivo
                                </span>
                            }
                        >
                            <div aria-live="polite" aria-atomic="true">
                                <MoneyText
                                    valueCents={totalCents}
                                    size="display"
                                />
                            </div>
                            <p className="mt-2 text-[12.5px] text-muted-foreground">
                                {nonEmptyRows.length}{' '}
                                {nonEmptyRows.length === 1
                                    ? 'despesa informada'
                                    : 'despesas informadas'}
                            </p>
                        </SectionCard>

                        <Alert variant="warning" role="note">
                            <Info aria-hidden="true" />
                            <AlertTitle>Análise assíncrona</AlertTitle>
                            <AlertDescription>
                                Despesas acima de {amountLimitLabel}, com data
                                posterior ao processamento ou com comprovante
                                repetido são aceitas no envio e avaliadas
                                durante a análise.
                            </AlertDescription>
                        </Alert>
                    </aside>
                </div>
            </div>

            <Dialog open={confirmOpen} onOpenChange={setConfirmOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Confirmar envio?</DialogTitle>
                        <DialogDescription>
                            Após o envio, os dados da solicitação não poderão
                            ser editados. O processamento acontecerá em segundo
                            plano e o resultado ficará disponível nos detalhes.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="rounded-xl border border-border bg-muted/60 p-4">
                        <p className="text-[12px] font-semibold tracking-[0.08em] text-muted-foreground uppercase">
                            Total solicitado
                        </p>
                        <MoneyText
                            valueCents={totalCents}
                            size="xl"
                            className="mt-1 block"
                        />
                        <p className="mt-1 text-[12.5px] text-muted-foreground">
                            {nonEmptyRows.length}{' '}
                            {nonEmptyRows.length === 1 ? 'despesa' : 'despesas'}{' '}
                            em {steps[currentStep].label.toLowerCase()}
                        </p>
                    </div>

                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => setConfirmOpen(false)}
                            disabled={processing}
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="button"
                            onClick={handleSubmit}
                            disabled={processing}
                            aria-busy={processing}
                        >
                            {processing ? (
                                <Spinner />
                            ) : (
                                <FileCheck2 aria-hidden="true" />
                            )}
                            {processing ? 'Enviando...' : 'Confirmar e enviar'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
