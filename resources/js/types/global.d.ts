import type { Auth } from "@/types/auth";

// Extend ImportMeta interface for Vite...
declare module "vite/client" {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module "@inertiajs/core" {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            business: {
                name: string;
                address: string | null;
                phone: string | null;
                location_code: string;
                receipt_footer: string | null;
            };
            saas: {
                business: { id: number; name: string; slug: string };
                location: { id: number; name: string; code: string } | null;
                locations: { id: number; name: string; code: string }[];
                subscription: {
                    status: "trialing" | "active" | "past_due" | "expired";
                    seat_quantity: number;
                    active_seats: number;
                    price_per_seat: number;
                    annual_price_per_seat: number;
                    annual_discount_percent: number;
                    billing_cycle: "monthly" | "yearly";
                    renewal_price: number;
                    trial_ends_at: string | null;
                    current_period_ends_at: string | null;
                    can_prorate_seat_addition: boolean;
                    permits_pos_operations: boolean;
                };
            } | null;
            auth: Auth;
            activeShift: {
                id: number;
                cashier_name: string;
                pos_machine_name: string;
                opened_at_short: string;
                opened_at_iso: string;
                opening_balance_formatted: string;
                expected_balance_formatted: string | null;
            } | null;
            selectedPosMachine: {
                id: number;
                name: string;
                code: string;
            } | null;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}

declare module "vue" {
    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
