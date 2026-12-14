export interface DoctorProfile {
    id: number;
    user_id?: number;
    name: string;
    specialty: string;
    qualification?: string | null;
    registration_number?: string | null;
    signature_path?: string | null;
    phone?: string;
    email: string;
    consultation_fee: number;
    room?: string;
    is_active: boolean;
    created_at?: string;
    updated_at?: string;
}

export type UserRole =
    | 'admin'
    | 'doctor'
    | 'receptionist'
    | 'inventory_manager'
    | 'inventory_staff';

export type User = {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    avatar?: string;
    email_verified_at?: string | null;
    created_at?: string;
    updated_at?: string;
    doctor?: DoctorProfile;
    [key: string]: unknown;
};

export type Auth = {
    user: User | null;
    doctor?: DoctorProfile | null;
    role?: UserRole;
};

export type LoginFormData = {
    email: string;
    password: string;
};
