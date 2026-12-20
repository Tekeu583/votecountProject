import { useEffect, useState } from 'react';
import { BarChart3, Percent, Trophy } from 'lucide-react';
import toast from 'react-hot-toast';
import { organizationsApi, resultsApi } from '@services/api';
import { FadeLoader } from 'react-spinners';
import StatCard from '@components/dashboard/StatCard';
import RankingTable from '@components/dashboard/RankingTable';

export default function ResultatsMember() {
    const [elections, setElections] = useState([]);
    const [selectedUuid, setSelectedUuid] = useState('');
    const [results, setResults] = useState([]);
    const [summary, setSummary] = useState(null);
    const [loading, setLoading] = useState(true);
    const [loadingResults, setLoadingResults] = useState(false);
    const [notReady, setNotReady] = useState(false);

    useEffect(() => {
        organizationsApi.getMemberElections()
            .then((response) => {
                const data = response.data?.data ?? [];
                setElections(data);
                setSelectedUuid(data[0]?.uuid ?? '');
            })
            .catch(() => toast.error('Impossible de charger les scrutins.'))
            .finally(() => setLoading(false));
    }, []);

    useEffect(() => {
        if (!selectedUuid) return;

        let cancelled = false;

        const loadResults = async () => {
            setLoadingResults(true);
            setNotReady(false);
            setResults([]);
            setSummary(null);

            try {
                const response = await resultsApi.final(selectedUuid);

                if (cancelled) return;

                const payload = response.data?.data ?? {};
                const rows = (payload.results ?? []).map((row, index) => ({
                    id: row.candidate_uuid ?? row.candidate_id ?? index,
                    name: row.candidate_name ?? row.name ?? `Candidat ${index + 1}`,
                    votes: row.total_votes ?? row.votes ?? 0,
                    percent: row.percentage ?? row.percent ?? 0,
                }));

                setResults(rows.sort((a, b) => b.votes - a.votes));
                setSummary(payload);
            } catch (error) {
                if (cancelled) return;

                if ([403, 404].includes(error.response?.status)) {
                    setNotReady(true);
                } else {
                    toast.error('Impossible de charger les résultats.');
                }
            } finally {
                if (!cancelled) {
                    setLoadingResults(false);
                }
            }
        };

        void loadResults();

        return () => {
            cancelled = true;
        };
    }, [selectedUuid]);

    if (loading) return <div className="flex min-h-[50vh] items-center justify-center"><FadeLoader color="#1e40af" /></div>;

    const selectedElection = elections.find((election) => election.uuid === selectedUuid);
    const totalVotes = summary?.total_votes ?? results.reduce((total, row) => total + Number(row.votes), 0);
    const winner = results[0];

    return <div className="space-y-6">
        <header>
            <p className="text-sm font-semibold uppercase tracking-widest text-[var(--color-primary)]">Espace membre</p>
            <h1 className="mt-2 text-3xl font-bold text-gray-900">Résultats</h1>
            <p className="mt-1 text-gray-500">Consultez les résultats publiés de vos organisations.</p>
        </header>
        {elections.length === 0 ? <div className="rounded-2xl border border-dashed border-gray-300 bg-white p-12 text-center text-gray-500">Aucun scrutin disponible.</div> : <>
            <select value={selectedUuid} onChange={(event) => setSelectedUuid(event.target.value)} className="input w-full max-w-lg">
                {elections.map((election) => <option key={election.uuid} value={election.uuid}>{election.title}</option>)}
            </select>{loadingResults ? <div className="rounded-2xl bg-white p-12 text-center text-gray-500">Chargement des résultats...</div> : notReady ? <div className="rounded-2xl bg-white p-12 text-center text-gray-500">Les résultats de ce scrutin ne sont pas encore publiés.</div> : <>
                <div className="grid gap-4 md:grid-cols-3">
                    <StatCard icon={BarChart3} title="Total des voix" value={totalVotes} color="bg-blue-50" />
                    <StatCard icon={Trophy} title="Premier candidat" value={winner?.name ?? '—'} color="bg-amber-50" />
                    <StatCard icon={Percent} title="Part du premier" value={winner ? `${winner.percent}%` : '—'} color="bg-green-50" />
                </div>
                <RankingTable data={results} /></>}</>}
        {selectedElection && !notReady && !loadingResults && results.length === 0 && <p className="text-sm text-gray-500">Aucun résultat détaillé pour {selectedElection.title}.</p>}
    </div>;
}
