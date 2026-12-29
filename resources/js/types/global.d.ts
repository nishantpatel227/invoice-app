import type { AxiosStatic } from 'axios';
import type { SharedProps } from './index';

declare global {
    interface Window {
        axios: AxiosStatic;
    }
}

// Shared Inertia props (HandleInertiaRequests::share) on every page
declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
        flashDataType: {
            composeInvoice?: number;
            composeEstimate?: number;
            // A paid feature on the free plan: opens the upgrade dialog (EnsureTeamCanUse, Controller::upgradePrompt)
            upgrade?: { feature: import('./index').Feature; message: string };
            toast?: {
                type?: 'success' | 'error' | 'info';
                message: string;
                action?: { label: string; url: string; method?: string; data?: Record<string, unknown> };
            };
        };
    }
}

declare module '*.vue' {
    import type { DefineComponent } from 'vue';
    const component: DefineComponent<object, object, unknown>;
    export default component;
}

export {};
