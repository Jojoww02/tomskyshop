import { LucideIcon } from 'lucide-react';

export interface BuyerSessionInfo {
    id: number;
    balance: number;
    phone?: string | null;
    status: string;
    membership_tier?: string;
    membership_tier_name?: string;
    membership_discount_percent?: number;
}

export interface Auth {
    user: User | null;
    buyer?: BuyerSessionInfo | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash?: {
        success?: string | null;
        error?: string | null;
    };
    [key: string]: unknown;
}

export type PageProps<TPageProps extends Record<string, unknown> = Record<string, unknown>> = SharedData & TPageProps;

export interface User {
    id: number;
    name: string;
    email: string;
    phone?: string | null;
    user_id?: string | null;
    role?: 'admin' | 'user';
    balance?: number;
    is_active?: boolean;
    is_admin?: boolean;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
