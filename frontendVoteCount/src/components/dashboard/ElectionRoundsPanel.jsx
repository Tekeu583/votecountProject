import { useEffect, useState } from 'react';
import toast from 'react-hot-toast';
import { electionsApi } from '@services/api';

export default function ElectionRoundsPanel({ electionUuid }) {
  const [rounds, setRounds] = useState([]);
  const [busy, setBusy] = useState(false);
  const load = async () => {
    try {
      const response = await electionsApi.getRounds(electionUuid);
      setRounds(response.data?.data ?? []);
    } catch { toast.error('Impossible de charger les tours.'); }
  };
  useEffect(() => { if (electionUuid) load(); }, [electionUuid]);

  const updateQuota = async (round, value) => {
    setBusy(true);
    try { await electionsApi.updateRound(electionUuid, round.uuid, { candidates_to_advance: Number(value) }); await load(); toast.success('Nombre de qualifiés enregistré.'); }
    catch (error) { toast.error(error.response?.data?.message ?? 'Modification impossible.'); }
    finally { setBusy(false); }
  };
  const start = async (round) => {
    setBusy(true);
    try { await electionsApi.startRound(electionUuid, round.uuid); await load(); toast.success(`Tour ${round.round_number} démarré.`); }
    catch (error) { toast.error(error.response?.data?.message ?? 'Démarrage impossible.'); }
    finally { setBusy(false); }
  };
  const resolveTie = async (round) => {
    const candidates = round.pending_tie_candidates ?? [];
    if (!candidates.length) return;
    const selection = window.prompt(`UUID du candidat retenu parmi : ${candidates.map((candidate) => `${candidate.full_name} (${candidate.uuid})`).join(', ')}`);
    if (!selection) return;
    setBusy(true);
    try { await electionsApi.resolveRoundTie(electionUuid, round.uuid, [selection.trim()]); await load(); toast.success('Égalité départagée.'); }
    catch (error) { toast.error(error.response?.data?.message ?? 'Choix refusé.'); }
    finally { setBusy(false); }
  };

  if (rounds.length < 2) return null;
  return <section className="bg-white border border-[var(--color-gray-light)] rounded-xl p-5 mb-6">
    <h2 className="text-lg font-semibold text-gray-900">Gestion des tours</h2>
    <div className="mt-4 space-y-3">{rounds.map((round) => <div key={round.uuid} className="flex flex-wrap items-center gap-3 border-t pt-3">
      <div className="min-w-40"><strong>Tour {round.round_number}</strong><p className="text-xs text-gray-500">{round.status} · {round.starts_at ? new Date(round.starts_at).toLocaleString() : '—'}</p></div>
      {round.candidates_to_advance != null && <label className="text-sm">Qualifiés <input type="number" min="1" defaultValue={round.candidates_to_advance} onBlur={(event) => Number(event.target.value) !== round.candidates_to_advance && updateQuota(round, event.target.value)} className="ml-2 w-20 border rounded px-2 py-1" /></label>}
      {round.status === 'scheduled' && <button disabled={busy} onClick={() => start(round)} className="btn-secondary px-3 py-2">Démarrer</button>}
      {round.status === 'waiting_tiebreak' && <button disabled={busy} onClick={() => resolveTie(round)} className="btn-secondary px-3 py-2">Départager l’égalité</button>}
    </div>)}</div>
  </section>;
}
