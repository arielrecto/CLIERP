export type FoundationNavItem = { title: string; href: string; permission?: string; icon?: string };

export type FoundationNavGroup = {
    key: string;
    name: string;
    group: string;
    icon: string;
    items: FoundationNavItem[];
};

export type FoundationShared = {
    company: { id: number; name: string; currency: string; timezone: string } | null;
    companies: { id: number; name: string }[];
    navigation: FoundationNavGroup[];
    isAdmin: boolean;
    permissions: string[];
} | null;

export type CompanyRow = {
    id: number;
    name: string;
    legal_name: string | null;
    tin: string | null;
    tax_class: string;
    currency: string;
    timezone: string;
    status: string;
    costing: string;
    invoice_prefix: string;
    coa_version: string | null;
    is_current: boolean;
};

export type UserRow = {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    two_factor: boolean;
    role_ids: number[];
    roles: string[];
};

export type RoleRow = { id: number; name: string; permissions: string[]; users_count: number };

export type ModuleRow = {
    key: string;
    name: string;
    group: string;
    requires: string[];
    installed: boolean;
    core: boolean;
    enabled: boolean;
};

export type PeriodRow = { id: number; number: number; starts_on: string; ends_on: string; status: 'open' | 'closed' | 'locked' };

export type SequenceRow = { prefix: string; label: string; last: number; next: string };

export type ActivityRow = { id: number; event: string; description: string; user: string | null; ip: string | null; at: string };

export type Paginated<T> = {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
};
