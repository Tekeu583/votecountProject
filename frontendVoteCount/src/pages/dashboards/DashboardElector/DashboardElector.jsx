import { useEffect, useMemo, useState } from 'react';
import { ArrowRight, CheckCircle2, Clock3, Vote } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import toast from 'react-hot-toast';
import { electorsApi } from '@services/api';
import { useAuth } from '@hooks/useAuth';
import { FadeLoader } from 'react-spinners';
import StatCard from '@components/dashboard/StatCard';

export default function DashboardElector() {
    const { user } = useAuth();
    const navigate = useNavigate();
    const [items, setItems] = useState([]);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        electorsApi.getMine()
            .then((response) => setItems(response.data?.data ?? []))
            .catch(() => toast.error('Impossible de charger votre espace électeur.'))
            .finally(() => setLoading(false));
    }, []);

    const stats = useMemo(() => ({
        total: items.length,
        pending: items.filter((item) => !item.elector?.has_voted && item.election?.status === 'ongoing').length,
        completed: items.filter((item) => item.elector?.has_voted).length,
    }), [items]);

    if (loading) return <div className="flex min-h-[50vh] items-center justify-center"><FadeLoader color="#1e40af" /></div>;

    return (
        <div className="space-y-8">
            <section className="rounded-3xl bg-[var(--color-dark)] p-8 text-white shadow-lg md:p-10">
                <p className="text-sm font-semibold uppercase tracking-widest text-blue-200">Espace électeur</p>
                <h1 className="mt-3 max-w-2xl text-3xl font-bold md:text-4xl">Bonjour {user?.first_name || 'et bienvenue'}.</h1>
                <p className="mt-3 max-w-xl text-sm leading-6 text-gray-200">Suivez vos scrutins et participez à chaque élection depuis un espace unique et sécurisé.</p>
                <button type="button" onClick={() => navigate('/voter/scrutins')} className="mt-6 inline-flex items-center gap-2 rounded-xl bg-white px-4 py-3 text-sm font-semibold text-[var(--color-dark)] hover:bg-blue-50">Voir mes scrutins <ArrowRight size={17} /></button>
            </section>

            <section className="grid gap-4 md:grid-cols-3">
                <StatCard title="Scrutins inscrits" value={stats.total} icon={Vote} delay={0} />
                <StatCard title="En cours" value={stats.pending} icon={Clock3} delay={100} />
                <StatCard title="Votes enregistrés" value={stats.completed} icon={CheckCircle2} delay={200} />
            </section>

            <section className="rounded-2xl border border-gray-200 bg-white p-6">
                <div className="flex items-center justify-between gap-4"><div><h2 className="text-lg font-semibold text-gray-900">Prochaine participation</h2><p className="mt-1 text-sm text-gray-500">Accédez rapidement à un scrutin en cours.</p></div><button type="button" onClick={() => navigate('/voter/scrutins')} className="text-sm font-semibold text-[var(--color-primary)] hover:underline">Tout voir</button></div>
                <div className="mt-5 overflow-x-auto">
                    <table className="w-full min-w-[620px] text-sm">
                        <thead className="text-left text-[var(--color-dark)]">
                            <tr>
                                <th className="pb-3">Élection</th>
                                <th>Statut</th>
                                <th>Date</th>
                                <th className="text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {items.filter((item) => !item.elector?.has_voted).slice(0, 3).map((item) => <tr key={item.election.uuid} className="border-t border-[var(--color-gray-light)]">
                                <td className="py-3 font-medium">{item.election.title}</td>
                                <td><span className="rounded px-2 py-1 text-xs bg-blue-100 text-blue-700">{item.election.status}</span></td>
                                <td className="text-gray-500">{item.election.start_at ? new Date(item.election.start_at).toLocaleDateString('fr-FR') : 'À venir'}</td>
                                <td className="text-right">
                                    <button type="button" onClick={() => navigate('/voter/scrutins')} className="font-semibold text-[var(--color-primary)]">Détails</button>
                                </td>
                            </tr>)}
                        </tbody>
                    </table>
                    {items.filter((item) => !item.elector?.has_voted).length === 0 && <p className="py-4 text-sm text-gray-500">Aucune participation en attente.</p>}
                </div>
            </section>
        </div>
    );
}