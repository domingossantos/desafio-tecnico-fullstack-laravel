export type RequestStatusValue =
    'draft' | 'pending' | 'processing' | 'processed' | 'failed';

export type ExpenseResultValue = 'approved' | 'rejected';

export type AttemptStatusValue = 'running' | 'succeeded' | 'failed';

export type SelectOption = {
    value: string;
    label: string;
};

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type ReimbursementFilters = {
    status: string | null;
    from: string | null;
    to: string | null;
};

export type ReimbursementRequestSummary = {
    uuid: string;
    protocol: string | null;
    status: RequestStatusValue;
    status_label: string;
    total_requested_cents: number;
    created_at: string | null;
    processed_at: string | null;
    expenses_count: number;
};

export type DashboardOverview = {
    counts: {
        total: number;
        draft: number;
        pending: number;
        processing: number;
        in_progress: number;
        processed: number;
        failed: number;
    };
    totals: {
        requested_cents: number;
        approved_cents: number;
        rejected_cents: number;
    };
    recentRequests: ReimbursementRequestSummary[];
};

export type DashboardPageProps = {
    overview: DashboardOverview;
};

export type ReimbursementExpenseFormData = {
    category: string;
    description: string;
    spent_on: string;
    amount: string;
    receipt_number: string;
    notes: string;
};

export type ReimbursementDraftExpense = ReimbursementExpenseFormData & {
    uuid?: string;
    category_label?: string;
    amount_cents?: number;
};

export type ReimbursementRequestDraft = {
    uuid: string;
    protocol: string | null;
    status: RequestStatusValue;
    status_label: string;
    requester_name: string;
    cpf: string;
    email: string;
    department: string;
    justification: string;
    total_requested_cents: number;
    expenses: ReimbursementDraftExpense[];
};

export type ReimbursementRejectionReason = {
    value: string;
    label: string;
};

export type ReimbursementExpenseDetail = ReimbursementDraftExpense & {
    uuid: string;
    category_label: string;
    amount_cents: number;
    result: ExpenseResultValue | null;
    result_label: string | null;
    rejection_reasons: ReimbursementRejectionReason[];
};

export type ProcessingAttemptItem = {
    uuid: string;
    attempt: number;
    status: AttemptStatusValue;
    status_label: string;
    started_at: string | null;
    finished_at: string | null;
    error: string | null;
};

export type ReimbursementRequestDetail = Omit<
    ReimbursementRequestDraft,
    'expenses'
> & {
    total_approved_cents: number;
    total_rejected_cents: number;
    approved_count: number;
    rejected_count: number;
    created_at: string | null;
    updated_at: string | null;
    submitted_at: string | null;
    processed_at: string | null;
    can: {
        update: boolean;
        submit: boolean;
        retry: boolean;
    };
    expenses: ReimbursementExpenseDetail[];
    processingAttempts: ProcessingAttemptItem[];
};

export type ReimbursementFormDefaults = {
    requester_name: string;
    email: string;
};

export type ReimbursementFormPageProps = {
    mode: 'create' | 'edit';
    request: ReimbursementRequestDraft | null;
    defaults: ReimbursementFormDefaults;
    categoryOptions: SelectOption[];
    amountLimitLabel: string;
    /** Etapa atual (1 a 3) restaurada de `?step=` pelo controller. */
    step: number;
};
