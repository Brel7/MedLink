import RoleDashboard from '@/components/medlink/role-dashboard';

export default function Dashboard({ displayName }: { displayName: string }) {
    return <RoleDashboard role="praticien" displayName={displayName} />;
}
