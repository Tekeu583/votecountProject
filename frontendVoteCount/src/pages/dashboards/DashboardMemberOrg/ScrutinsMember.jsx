import { useEffect, useMemo, useState } from 'react';
import { BarChart3, CalendarDays, Search, Vote, X } from 'lucide-react';
import toast from 'react-hot-toast';
import { organizationsApi } from '@services/api';
import { FadeLoader } from 'react-spinners';
import TextInput from '@components/ui/TextInput';
import StatCard from '@components/dashboard/StatCard';
import ScrutinsTable from '@components/dashboard/ScrutinsTable';

const statusLabel = (status) => {
    if (status === 'ongoing') return 'En cours';
    if (['published', 'scheduled'].includes(status)) return 'A venir';
    if (['closed', 'completed', 'archived'].includes(status)) return 'Termine';
    return status || 'Indisponible';
};

function ElectionModal({ election, onClose }) {
    if (!election) return null;
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onMouseDown={onClose} role="presentation">
            <div className="w-full max-w-lg rounded-2xl bg-white shadow-2xl" onMouseDown={(event) => event.stopPropagation()} role="dialog" aria-modal="true">
                <div className="flex items-start justify-between border-b border-gray-100 p-6">
                    <div><p className="text-xs font-semibold uppercase tracking-widest text-[var(--color-primary)]">Scrutin</p><h2 className="mt-1 text-xl font-bold text-gray-900">{election.title}</h2></div>
                    <button type="button" onClick={onClose} aria-label="Fermer" className="rounded-lg p-2 text-gray-500 hover:bg-gray-100"><X size={20} /></button>
                </div>
                <div className="space-y-4 p-6">
                    <p className="text-sm leading-6 text-gray-600">{election.description || election.short_description || 'Aucune description disponible.'}</p>
                    <div className="grid gap-3 sm:grid-cols-2"><div className="rounded-xl bg-gray-50 p-4"><p className="text-xs text-gray-500">Statut</p><p className="mt-1 font-semibold text-gray-900">{statusLabel(election.status)}</p></div><div className="rounded-xl bg-gray-50 p-4"><p className="text-xs text-gray-500">Type de vote</p><p className="mt-1 font-semibold text-gray-900">{election.vote_type_label || 'Vote standard'}</p></div></div>
                    <p className="text-sm text-gray-500">Les membres peuvent consulter les informations du scrutin. La participation au vote dépend de leur inscription comme électeur.</p>
                </div>
            </div>
        </div>
    );
}

export default function ScrutinsMember() {
    const [elections, setElections] = useState([]);
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('Tous');
    const [selected, setSelected] = useState(null);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        organizationsApi.getMemberElections()
            .then((response) => setElections(response.data?.data ?? []))
            .catch(() => toast.error('Impossible de charger les scrutins.'))
            .finally(() => setLoading(false));
    }, []);

    const filtered = useMemo(() => elections.filter((election) => {
        const matchesSearch = election.title?.toLowerCase().includes(search.trim().toLowerCase());
        const matchesFilter = filter === 'Tous' || statusLabel(election.status) === filter;
        return matchesSearch && matchesFilter;
    }), [elections, search, filter]);

    const tableRows = filtered.map((election) => ({
        ...election,
        id: election.uuid,
        name: election.title,
        status: ['closed', 'completed', 'archived'].includes(election.status)
            ? 'TERMINÉ'
            : election.status === 'ongoing'
                ? 'EN COURS'
                : 'À VENIR',
        status_label: statusLabel(election.status),
        statistics: { participation_rate: election.statistics?.participation_rate ?? 0 },
    }));

    if (loading) return <div className="flex min-h-[50vh] items-center justify-center"><FadeLoader color="#1e40af" /></div>;

    return (
        <div className="space-y-6"><header><p className="text-sm font-semibold uppercase tracking-widest text-[var(--color-primary)]">Espace membre</p><h1 className="mt-2 text-3xl font-bold text-gray-900">Les scrutins</h1><p className="mt-1 text-gray-500">Consultez les scrutins de vos organisations.</p></header>
            <div className="grid gap-4 md:grid-cols-3"><StatCard title="Scrutins" value={elections.length} icon={BarChart3} delay={0} /><StatCard title="En cours" value={elections.filter((election) => election.status === 'ongoing').length} icon={CalendarDays} delay={100} /><StatCard title="Terminés" value={elections.filter((election) => ['closed', 'completed', 'archived'].includes(election.status)).length} icon={Vote} delay={200} /></div>
            <div className="flex flex-col gap-3 md:flex-row"><TextInput value={search} onChange={(event) => setSearch(event.target.value)} iconLeft={Search} placeholder="Rechercher un scrutin..." className="w-full md:max-w-sm" /><div className="flex gap-2 overflow-x-auto pb-1">{['Tous', 'En cours', 'A venir', 'Termine'].map((value) => <button type="button" key={value} onClick={() => setFilter(value)} className={`whitespace-nowrap rounded-full px-4 py-2 text-sm font-medium ${filter === value ? 'bg-[var(--color-primary)] text-white' : 'bg-gray-100 text-gray-600'}`}>{value}</button>)}</div></div>
            <ScrutinsTable elections={tableRows} onSelect={setSelected} actionLabel="Détails" />
            <ElectionModal election={selected} onClose={() => setSelected(null)} />
        </div>
    );
}
