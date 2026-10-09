import RoleDashboard from '@/components/medlink/role-dashboard';

export default function Dashboard({ firstName }: { firstName: string }) {
    return <RoleDashboard role="administratif" firstName={firstName} />;
}
