// Shapes of the account/security data on the Profile page (ProfileController::edit).

export interface DeviceInfo {
    label: string;
    browser: string;
    os: string | null;
    type: 'desktop' | 'phone' | 'tablet';
}

export interface UserDevice {
    id: number;
    device: DeviceInfo;
    ip: string | null;
    last_active_at: string | null;
    signed_in_at: string | null;
    current: boolean;
}

export interface LoginEvent {
    id: number;
    event: string;
    method: string | null;
    device: DeviceInfo;
    ip: string | null;
    at: string;
}

export interface Passkey {
    id: number;
    name: string;
    created_at: string;
    last_used_at: string | null;
}

export interface SocialAccount {
    id: number;
    provider: string;
    email: string | null;
    created_at: string;
}

export interface SocialProvider {
    key: string;
    label: string;
}
