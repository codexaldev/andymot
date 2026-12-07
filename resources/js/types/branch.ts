export type BranchContextModeCode =
    | 'branch'
    | 'global_operational'
    | 'global_fiscal';

export type BranchSummary = {
    id: number;
    code: string;
    name: string;
    is_main?: boolean;
    sunat_establishment_code?: string;
};

export type BranchItem = {
    id: number;
    code: string;
    name: string;
    address: string;
    fiscal_address: string;
    ubigeo: string;
    sunat_establishment_code: string;
    phone: string;
    is_main: boolean;
    is_active: boolean;
    users_count: number;
};

export type BranchContextProp = {
    mode: BranchContextModeCode;
    is_global: boolean;
    current_branch: {
        id: number;
        code: string;
        name: string;
        sunat_establishment_code: string;
    } | null;
    available_branches: Array<{
        id: number;
        code: string;
        name: string;
        is_main: boolean;
    }>;
    can_switch: boolean;
    can_global_operational: boolean;
    can_global_fiscal: boolean;
};
