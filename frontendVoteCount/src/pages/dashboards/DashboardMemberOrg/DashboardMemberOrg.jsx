import { useEffect, useMemo, useState } from 'react';
import { Building2, CalendarDays, ChevronRight, ShieldCheck, Users, X } from 'lucide-react';
import toast from 'react-hot-toast';
import { organizationsApi } from '@services/api';
import { FadeLoader } from 'react-spinners';
import StatCard from '@components/dashboard/StatCard';

const roleLabels = {
    owner: 'Propriétaire',
    admin: 'Administrateur',
    member: 'Membre',
    viewer: 'Observateur',
};

const formatDate = (value) => value
    ? new Date(value).toLocaleDateString('fr-FR', { day: '2-digit', month: 'long', year: 'numeric' })
    : 'Date non disponible';

function OrganizationModal({ organization, onClose }) {
    if (!organization) return null;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="presentation" onMouseDown={onClose}>
            <div className="w-full max-w-lg rounded-2xl bg-white shadow-2xl" role="dialog" aria-modal="true" onMouseDown={(event) => event.stopPropagation()}>
                <div className="flex items-start justify-between border-b border-gray-100 p-6">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-widest text-[var(--color-primary)]">Mon organisation</p>
                        <h2 className="mt-1 text-xl font-bold text-gray-900">{organization.name}</h2>
                    </div>
                    <button type="button" onClick={onClose} className="rounded-lg p-2 text-gray-500 hover:bg-gray-100" aria-label="Fermer"><X size={20} /></button>
                </div>
                <div className="space-y-4 p-6">
                    <p className="text-sm leading-6 text-gray-600">{organization.description || 'Vous êtes membre de cette organisation.'}</p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="rounded-xl bg-gray-50 p-4"><ShieldCheck size={18} className="mb-2 text-[var(--color-primary)]" /><p className="text-xs text-gray-500">Votre rôle</p><p className="mt-1 font-semibold text-gray-900">{roleLabels[organization.role] || organization.role || 'Membre'}</p></div>
                        <div className="rounded-xl bg-gray-50 p-4"><CalendarDays size={18} className="mb-2 text-[var(--color-primary)]" /><p className="text-xs text-gray-500">Membre depuis</p><p className="mt-1 font-semibold text-gray-900">{formatDate(organization.pivot?.joined_at)}</p></div>
                    </div>
                    <div className="rounded-xl border border-blue-100 bg-blue-50 p-4 text-sm text-blue-900">Pour modifier votre rôle ou vos accès, contactez le propriétaire de l’organisation.</div>
                </div>
            </div>
        </div>
    );
}

export default function DashboardMemberOrg() {
    const [organizations, setOrganizations] = useState([]);
    const [selected, setSelected] = useState(null);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        organizationsApi.getMyOrganizations()
            .then((response) => setOrganizations(response.data?.data ?? []))
            .catch(() => toast.error('Impossible de charger vos organisations.'))
            .finally(() => setLoading(false));
    }, []);

    const stats = useMemo(() => ({
        organizations: organizations.length,
        elections: organizations.reduce((total, organization) => total + Number(organization.elections_count ?? 0), 0),
        members: organizations.reduce((total, organization) => total + Number(organization.users_count ?? 0), 0),
    }), [organizations]);

    if (loading) return <div className="flex min-h-[50vh] items-center justify-center"><FadeLoader color="#1e40af" /></div>;

    return (
        <div className="space-y-8">
            <header>
                <p className="text-sm font-semibold uppercase tracking-widest text-[var(--color-primary)]">Espace membre</p>
                <h1 className="mt-2 text-3xl font-bold text-gray-900">Mes organisations</h1>
                <p className="mt-1 text-gray-500">Consultez vos organisations et les informations liées à votre participation.</p>
            </header>

            <section className="grid gap-4 md:grid-cols-3">
                <StatCard title="Organisations" value={stats.organizations} icon={Building2} delay={0} />
                <StatCard title="Scrutins associés" value={stats.elections} icon={CalendarDays} delay={100} />
                <StatCard title="Membres visibles" value={stats.members} icon={Users} delay={200} />
            </section>

            {organizations.length === 0 ? (
                <div className="rounded-2xl border border-dashed border-gray-300 bg-white p-12 text-center"><Building2 size={40} className="mx-auto mb-3 text-gray-300" /><h2 className="font-semibold text-gray-800">Aucune organisation</h2><p className="mt-1 text-sm text-gray-500">Les organisations qui vous ajoutent apparaîtront ici.</p></div>
            ) : (
                <section className="overflow-x-auto rounded-xl bg-white p-5 shadow">
                    <table className="w-full min-w-[650px] text-sm"><thead className="text-left text-[var(--color-dark)]"><tr><th className="pb-3">Organisation</th><th>Rôle</th><th>Scrutins</th><th>Membres</th><th>Statut</th><th className="text-right">Action</th></tr></thead><tbody>{organizations.map((organization) => <tr key={organization.uuid} className="border-t border-[var(--color-gray-light)]"><td className="py-3 font-medium">{organization.name}</td><td>{roleLabels[organization.role] || organization.role || 'Membre'}</td><td>{organization.statistics?.elections_count ?? organization.elections_count ?? 0}</td><td>{organization.statistics?.users_count ?? organization.users_count ?? 0}</td><td><span className="rounded bg-green-100 px-2 py-1 text-xs text-green-700">Actif</span></td><td className="text-right"><button type="button" onClick={() => setSelected(organization)} className="inline-flex items-center gap-1 font-semibold text-[var(--color-primary)]">Détails <ChevronRight size={16} /></button></td></tr>)}</tbody></table>
                </section>
            )}

            <OrganizationModal organization={selected} onClose={() => setSelected(null)} />
        </div>
    );
}