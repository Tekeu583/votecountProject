
import { useEffect, useMemo, useState } from 'react';
import { BarChart3, Percent, Trophy, Wifi, WifiOff } from 'lucide-react';
import toast from 'react-hot-toast';
import { candidatesApi, electorsApi, resultsApi } from '@services/api';
import { FadeLoader } from 'react-spinners';
import RankingTable from '@components/dashboard/RankingTable';
import StatCard from '@components/dashboard/StatCard';
import { useLiveResults } from '@hooks/useLiveResults';

export default function ResultatElector() {
    const [elections, setElections] = useState([]);
    const [selectedUuid, setSelectedUuid] = useState('');
    const [results, setResults] = useState([]);
    const [summary, setSummary] = useState(null);
    const [liveInitial, setLiveInitial] = useState(null);
    const [loadingElections, setLoadingElections] = useState(true);
    const [loadingResults, setLoadingResults] = useState(false);
    const [notReady, setNotReady] = useState(false);

    // La liste provient uniquement de /electors/mine : l'électeur ne peut pas
    // sélectionner un scrutin auquel il n'est pas inscrit depuis cette page.
    useEffect(() => {
        let cancelled = false;

        electorsApi.getMine()
            .then((response) => {
                if (cancelled) return;

                const data = response.data?.data ?? [];
                const enrolledElections = data
                    .map((item) => item.election)
                    .filter(Boolean);

                setElections(enrolledElections);
                setSelectedUuid(enrolledElections[0]?.uuid ?? '');
            })
            .catch(() => {
                if (!cancelled) toast.error('Impossible de charger vos scrutins.');
            })
            .finally(() => {
                if (!cancelled) setLoadingElections(false);
            });

        return () => {
            cancelled = true;
        };
    }, []);

    const selectedElection = useMemo(
        () => elections.find((election) => election.uuid === selectedUuid) ?? null,
        [elections, selectedUuid]
    );
    const liveEnabled = selectedElection?.real_time_results === true
        && selectedElection?.status === 'ongoing';
    const { liveScores, connected } = useLiveResults(
        selectedElection?.uuid,
        liveEnabled,
        liveInitial,
        selectedElection?.public_results !== true
    );

    useEffect(() => {
        if (!selectedUuid) {
            setResults([]);
            setSummary(null);
            setLiveInitial(null);
            setNotReady(false);
            return;
        }

        let cancelled = false;

        const loadResults = async () => {
            setLoadingResults(true);
            setNotReady(false);
            setResults([]);
            setSummary(null);
            setLiveInitial(null);

            try {
                if (liveEnabled) {
                    const response = await resultsApi.live(selectedUuid);

                    if (!cancelled) {
                        setLiveInitial(response.data?.data ?? null);
                    }
                    return;
                }

                const [resultsResponse, candidatesResponse] = await Promise.all([
                    resultsApi.final(selectedUuid),
                    candidatesApi.getAll(selectedUuid).catch(() => ({ data: { data: [] } })),
                ]);

                if (cancelled) return;

                const payload = resultsResponse.data?.data ?? {};
                const candidatesByUuid = Object.fromEntries(
                    (candidatesResponse.data?.data ?? []).map((candidate) => [candidate.uuid, candidate])
                );
                const rows = (payload.results ?? [])
                    .map((result, index) => ({
                        id: result.candidate_uuid ?? result.candidate_id ?? index,
                        name: result.candidate_name
                            ?? candidatesByUuid[result.candidate_uuid]?.full_name
                            ?? `Candidat ${index + 1}`,
                        votes: result.total_votes ?? result.votes ?? 0,
                        percent: result.percentage ?? result.percent ?? 0,
                    }))
                    .sort((a, b) => b.votes - a.votes);

                setSummary(payload);
                setResults(rows);
            } catch (error) {
                if (cancelled) return;

                if ([403, 404].includes(error.response?.status)) {
                    setNotReady(true);
                } else {
                    toast.error('Impossible de charger les résultats.');
                }
            } finally {
                if (!cancelled) setLoadingResults(false);
            }
        };

        void loadResults();

        return () => {
            cancelled = true;
        };
    }, [selectedUuid, liveEnabled]);

    const liveRows = useMemo(() => (liveScores?.scores ?? []).map((score, index) => ({
        id: score.candidate_uuid ?? index,
        name: score.full_name ?? `Candidat ${index + 1}`,
        votes: score.vote_count ?? 0,
        percent: score.percentage ?? 0,
    })), [liveScores]);
    const displayedResults = liveEnabled ? liveRows : results;
    const displayedSummary = liveEnabled ? liveScores : summary;
    const totalVotes = displayedSummary?.total_votes
        ?? displayedResults.reduce((total, row) => total + Number(row.votes), 0);
    const winner = displayedResults[0];

    if (loadingElections) {
        return <div className="flex min-h-[50vh] items-center justify-center"><FadeLoader color="#1e40af" /></div>;
    }

    return (
        <div className="space-y-6">
            <header>
                <p className="text-sm font-semibold uppercase tracking-widest text-[var(--color-primary)]">Espace électeur</p>
                <h1 className="mt-2 text-3xl font-bold text-gray-900">Résultats</h1>
                <p className="mt-1 text-gray-500">Consultez les résultats des scrutins auxquels vous êtes inscrit.</p>
            </header>

            {elections.length === 0 ? (
                <div className="rounded-2xl border border-dashed border-gray-300 bg-white p-12 text-center text-gray-500">
                    Vous n'êtes inscrit à aucun scrutin pour le moment.
                </div>
            ) : (
                <>
                    <label className="block max-w-lg">
                        <span className="mb-2 block text-sm font-medium text-gray-700">Scrutin</span>
                        <select value={selectedUuid} onChange={(event) => setSelectedUuid(event.target.value)} className="input w-full">
                            {elections.map((election) => (
                                <option key={election.uuid} value={election.uuid}>{election.title}</option>
                            ))}
                        </select>
                    </label>

                    {loadingResults ? (
                        <div className="rounded-2xl bg-white p-12 text-center text-gray-500">Chargement des résultats...</div>
                    ) : notReady ? (
                        <div className="rounded-2xl bg-white p-12 text-center text-gray-500">
                            Les résultats de ce scrutin ne sont pas encore publiés ou calculés.
                        </div>
                    ) : (
                        <>
                            {liveEnabled && (
                                <div className={`inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-medium ${connected ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600'}`}>
                                    {connected ? <Wifi size={15} /> : <WifiOff size={15} />}
                                    {connected ? 'Résultats provisoires en direct' : 'Connexion aux résultats en direct...'}
                                </div>
                            )}
                            <div className="grid gap-4 md:grid-cols-3">
                                <StatCard icon={BarChart3} title="Total des voix" value={totalVotes} color="bg-blue-50" />
                                <StatCard icon={Trophy} title="En tête" value={winner?.name ?? '—'} color="bg-amber-50" />
                                <StatCard icon={Percent} title="Part du premier" value={winner ? `${winner.percent}%` : '—'} color="bg-green-50" />
                            </div>
                            <RankingTable data={displayedResults} />
                            {displayedResults.length === 0 && selectedElection && (
                                <p className="text-sm text-gray-500">Aucun résultat détaillé pour {selectedElection.title}.</p>
                            )}
                        </>
                    )}
                </>
            )}
        </div>
    );
}
