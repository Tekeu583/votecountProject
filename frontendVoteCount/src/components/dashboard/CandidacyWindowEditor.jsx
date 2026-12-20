import { useEffect, useState } from 'react';
import { CalendarClock } from 'lucide-react';
import toast from 'react-hot-toast';
import { electionsApi } from '@services/api';

const localInput = (value) => {
  if (!value) return '';
  const date = new Date(value);
  const pad = (number) => String(number).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
};

export default function CandidacyWindowEditor({ election, onSaved }) {
  const [startsAt, setStartsAt] = useState('');
  const [endsAt, setEndsAt] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    setStartsAt(localInput(election?.candidacy_start_at));
    setEndsAt(localInput(election?.candidacy_end_at));
  }, [election?.uuid, election?.candidacy_start_at, election?.candidacy_end_at]);

  if (!election?.accepts_candidates || election.election_mode !== 'public') return null;
  if ((election.candidate_applications_count ?? 0) > 0) {
    return <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
      <strong>Période de candidature verrouillée.</strong> Au moins une candidature a été déposée pour cette élection.
    </div>;
  }
  if (election.status !== 'published') return null;

  const submit = async (event) => {
    event.preventDefault();
    if (!startsAt || !endsAt || new Date(endsAt) <= new Date(startsAt)) {
      toast.error('La clôture doit être après l’ouverture des candidatures.');
      return;
    }
    if (election.start_at && new Date(endsAt) > new Date(election.start_at)) {
      toast.error('La clôture doit avoir lieu au plus tard au début du vote.');
      return;
    }
    setSaving(true);
    try {
      await electionsApi.updateCandidacyWindow(election.uuid, {
        candidacy_start_at: new Date(startsAt).toISOString(),
        candidacy_end_at: new Date(endsAt).toISOString(),
      });
      toast.success('Période de candidature mise à jour.');
      onSaved?.();
    } catch (error) {
      toast.error(error.response?.data?.message ?? 'Impossible de modifier la période.');
    } finally {
      setSaving(false);
    }
  };

  return <form onSubmit={submit} className="rounded-xl border border-blue-200 bg-blue-50/60 p-4 space-y-3">
    <div className="flex items-start gap-2">
      <CalendarClock size={18} className="mt-0.5 text-blue-700" />
      <div><h2 className="font-semibold text-gray-900">Période de candidature</h2>
        <p className="text-xs text-gray-600">Modifiable tant qu’aucune candidature n’a été déposée.</p></div>
    </div>
    <div className="grid sm:grid-cols-2 gap-3">
      <label className="text-xs font-medium text-gray-700">Ouverture
        <input type="datetime-local" required value={startsAt} onChange={(event) => setStartsAt(event.target.value)} className="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" />
      </label>
      <label className="text-xs font-medium text-gray-700">Clôture
        <input type="datetime-local" required value={endsAt} onChange={(event) => setEndsAt(event.target.value)} className="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" />
      </label>
    </div>
    <button type="submit" disabled={saving} className="btn-primary px-4 py-2 disabled:opacity-50">{saving ? 'Enregistrement…' : 'Enregistrer les dates'}</button>
  </form>;
}
