import { useEffect, useMemo, useState } from 'react';
import { BarChart3, CheckCircle2, Clock3, Search, Vote } from 'lucide-react';
import toast from 'react-hot-toast';
import { electorsApi } from '@services/api';
import TextInput from '@components/ui/TextInput';
import { FadeLoader } from 'react-spinners';
import ElectionAccessModal from './ElectionAccessModal';
import StatCard from '@components/dashboard/StatCard';
import ScrutinsTable from '@components/dashboard/ScrutinsTable';

const statusLabel = (election, hasVoted) => {
    if (hasVoted) return 'Vote enregistré';
    if (election.status === 'ongoing') return 'En cours';
    if (['published', 'scheduled'].includes(election.status)) return 'À venir';
    if (['closed', 'completed', 'archived', 'cancelled'].includes(election.status)) return 'Terminé';
    return election.status_label || 'Non disponible';
};

export default function ScrutinsElector() {
    const [items, setItems] = useState([]);
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('Tous');
    const [selected, setSelected] = useState(null);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        electorsApi.getMine()
            .then((response) => setItems(response.data?.data ?? []))
            .catch(() => toast.error('Impossible de charger vos scrutins.'))
            .finally(() => setLoading(false));
    }, []);

    const filteredItems = useMemo(() => items.filter((item) => {
        const title = item.election?.title?.toLowerCase() ?? '';
        const status = statusLabel(item.election, item.elector?.has_voted);
        return title.includes(search.trim().toLowerCase()) && (filter === 'Tous' || status === filter);
    }), [items, search, filter]);

    const stats = useMemo(() => ({
        total: items.length,
        pending: items.filter((item) => !item.elector?.has_voted).length,
        completed: items.filter((item) => item.elector?.has_voted).length,
    }), [items]);

    const tableRows = filteredItems.map((item) => ({
        ...item.election,
        id: item.election.uuid,
        name: item.election.title,
        status: item.elector?.has_voted ? 'TERMINÉ' : item.election.status === 'ongoing' ? 'EN COURS' : 'À VENIR',
        status_label: statusLabel(item.election, item.elector?.has_voted),
        statistics: { participation_rate: item.elector?.has_voted ? 100 : 0 },
        _item: item,
    }));

    if (loading) return <div className="flex min-h-[50vh] items-center justify-center"><FadeLoader color="#1e40af" /></div>;

    return (
        <div className="space-y-6">
            <header>
                <p className="text-sm font-semibold uppercase tracking-widest text-[var(--color-primary)]">Espace électeur</p>
                <h1 className="mt-2 text-3xl font-bold text-gray-900">Mes scrutins</h1>
                <p className="mt-1 text-gray-500">Retrouvez les élections auxquelles vous êtes inscrit.</p>
            </header>

            <div className="grid gap-4 md:grid-cols-3"><StatCard title="Scrutins inscrits" value={stats.total} icon={BarChart3} delay={0} /><StatCard title="À traiter" value={stats.pending} icon={Clock3} delay={100} /><StatCard title="Votes enregistrés" value={stats.completed} icon={CheckCircle2} delay={200} /></div>

            <div className="flex flex-col gap-3 md:flex-row">
                <TextInput value={search} onChange={(event) => setSearch(event.target.value)} iconLeft={Search} placeholder="Rechercher un scrutin..." className="w-full md:max-w-sm" />
                <div className="flex gap-2 overflow-x-auto pb-1">
                    {['Tous', 'En cours', 'À venir', 'Vote enregistré', 'Terminé'].map((value) => (
                        <button key={value} type="button" onClick={() => setFilter(value)} className={`whitespace-nowrap rounded-full px-4 py-2 text-sm font-medium ${filter === value ? 'bg-[var(--color-primary)] text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200'}`}>
                            {value}
                        </button>
                    ))}
                </div>
            </div>

            <ScrutinsTable elections={tableRows} onSelect={(row) => setSelected(row._item)} actionLabel="Détails" />

            {selected && <ElectionAccessModal item={selected} onClose={() => setSelected(null)} />}
        </div>
    );
}
