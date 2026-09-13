import { useEffect, useMemo, useState } from 'react';
import { Building2, Search, ShieldCheck, Users, X } from 'lucide-react';
import toast from 'react-hot-toast';
import { organizationsApi } from '@services/api';
import { FadeLoader } from 'react-spinners';
import TextInput from '@components/ui/TextInput';

const roleLabels = {
    owner: 'Propriétaire',
    admin: 'Administrateur',
    member: 'Membre',
    viewer: 'Observateur',
};

function OrganizationModal({ organization, onClose }) {
    if (!organization) return null;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="presentation" onMouseDown={onClose}>
            <div className="w-full max-w-lg rounded-xl bg-white shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="member-organization-title" onMouseDown={(event) => event.stopPropagation()}>
                <div className="flex items-start justify-between border-b border-gray-100 p-6">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-widest text-[var(--color-primary)]">Organisation</p>
                        <h2 id="member-organization-title" className="mt-1 text-xl font-bold text-gray-900">{organization.name}</h2>
                    </div>
                    <button type="button" onClick={onClose} className="rounded-lg p-2 text-gray-500 hover:bg-gray-100" aria-label="Fermer"><X size={20} /></button>
                </div>
                <div className="space-y-4 p-6">
                    <p className="text-sm leading-6 text-gray-600">{organization.description || 'Aucune description disponible.'}</p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="rounded-lg bg-gray-50 p-4"><ShieldCheck size={18} className="mb-2 text-[var(--color-primary)]" /><p className="text-xs text-gray-500">Votre rôle</p><p className="mt-1 font-semibold text-gray-900">{roleLabels[organization.role] || organization.role || 'Membre'}</p></div>
                        <div className="rounded-lg bg-gray-50 p-4"><Users size={18} className="mb-2 text-[var(--color-primary)]" /><p className="text-xs text-gray-500">Membres</p><p className="mt-1 font-semibold text-gray-900">{organization.statistics?.users_count ?? organization.users_count ?? 0}</p></div>
                    </div>
                    <p className="rounded-lg border border-blue-100 bg-blue-50 p-4 text-sm text-blue-900">Pour modifier votre rôle ou vos accès, contactez le propriétaire de l’organisation.</p>
                </div>
            </div>
        </div>
    );
}

export default function OrganisationsMember() {
    const [organizations, setOrganizations] = useState([]);
    const [search, setSearch] = useState('');
    const [selected, setSelected] = useState(null);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        organizationsApi.getMyOrganizations()
            .then((response) => setOrganizations(response.data?.data ?? []))
            .catch(() => toast.error('Impossible de charger vos organisations.'))
            .finally(() => setLoading(false));
    }, []);

    const filteredOrganizations = useMemo(() => {
        const query = search.trim().toLowerCase();
        return organizations.filter((organization) =>
            !query || organization.name?.toLowerCase().includes(query)
        );
    }, [organizations, search]);

    if (loading) return <div className="flex min-h-[50vh] items-center justify-center"><FadeLoader color="#1e40af" /></div>;

    return (
        <div className="space-y-6">
            <header>
                <p className="text-sm font-semibold uppercase tracking-widest text-[var(--color-primary)]">Espace membre</p>
                <h1 className="mt-2 text-3xl font-bold text-gray-900">Mes organisations</h1>
                <p className="mt-1 text-gray-500">Consultez toutes les organisations auxquelles vous appartenez.</p>
            </header>

            <div className="max-w-md">
                <TextInput value={search} onChange={(event) => setSearch(event.target.value)} iconLeft={Search} placeholder="Rechercher une organisation..." className="w-full" />
            </div>

            <section className="overflow-x-auto rounded-xl bg-white p-5 shadow">
                <table className="w-full min-w-[700px] text-sm">
                    <thead className="bg-[var(--color-gray-light)] text-left text-xs uppercase text-[var(--color-dark)]"><tr><th className="px-4 py-3">Organisation</th><th className="px-4 py-3">Votre rôle</th><th className="px-4 py-3">Scrutins</th><th className="px-4 py-3">Membres</th><th className="px-4 py-3">Statut</th><th className="px-4 py-3 text-right">Action</th></tr></thead>
                    <tbody>
                        {filteredOrganizations.map((organization) => <tr key={organization.uuid} className="border-t border-[var(--color-gray-light)] hover:bg-[var(--color-gray-light)]"><td className="px-4 py-3 font-medium text-[var(--color-dark)]"><span className="inline-flex items-center gap-2"><Building2 size={17} className="text-[var(--color-primary)]" />{organization.name}</span></td><td className="px-4 py-3">{roleLabels[organization.role] || organization.role || 'Membre'}</td><td className="px-4 py-3">{organization.statistics?.elections_count ?? organization.elections_count ?? 0}</td><td className="px-4 py-3">{organization.statistics?.users_count ?? organization.users_count ?? 0}</td><td className="px-4 py-3"><span className="rounded bg-green-100 px-2 py-1 text-xs font-medium text-green-700">Actif</span></td><td className="px-4 py-3 text-right"><button type="button" onClick={() => setSelected(organization)} className="font-semibold text-[var(--color-primary)] hover:underline">Détails</button></td></tr>)}
                        {filteredOrganizations.length === 0 && <tr><td colSpan="6" className="px-4 py-10 text-center text-gray-500">Aucune organisation trouvée.</td></tr>}
                    </tbody>
                </table>
            </section>

            <OrganizationModal organization={selected} onClose={() => setSelected(null)} />
        </div>
    );
}
