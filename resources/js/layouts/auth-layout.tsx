import BandeauMaintenance from '@/components/medlink/bandeau-maintenance';
import AuthLayoutTemplate from '@/layouts/auth/auth-split-layout';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    return (
        <AuthLayoutTemplate title={title} description={description}>
            <BandeauMaintenance />
            {children}
        </AuthLayoutTemplate>
    );
}
