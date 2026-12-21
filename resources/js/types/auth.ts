import type { Appearance } from '@/hooks/use-appearance';

export type User = {
    id: number;
    name: string;
    email: string;
    aparencia: Appearance;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};
