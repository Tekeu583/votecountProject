import { useCallback, useEffect, useMemo, useState } from 'react';
import { CheckCircle, CheckSquare, Clock, Edit2, Loader2, Mail, Plus, Search, ShieldCheck, Square, Trash2, Upload } from 'lucide-react';
import toast from 'react-hot-toast';
import { FadeLoader } from 'react-spinners';
import TextInput from '@components/ui/TextInput';
import { electorsApi, staffApi } from '@services/api';
import ElecteursModal from '../DashboardAdminOrg/ElecteursModal';

const VoteBadge = ({ hasVoted }) => hasVoted
    ? <span className="inline-flex items-center gap-1 rounded-full bg-green-100 px-2 py-1 text-xs text-green-700"><CheckCircle size={11} /> Voté</span>
    : <span className="inline-flex items-center gap-1 rounded-full bg-yellow-100 px-2 py-1 text-xs text-yellow-700"><Clock size={11} /> Non voté</span>;

export default function ElecteursManager() {
    const [elections, setElections] = useState([]);
    const [electors, setElectors] = useState([]);
    const [electionUuid, setElectionUuid] = useState('');
    const [search, setSearch] = useState('');
    const [status, setStatus] = useState('all');
    const [selected, setSelected] = useState(null);
    const [selectedIds, setSelectedIds] = useState(new Set());
    const [modalOpen, setModalOpen] = useState(false);
    const [loading, setLoading] = useState(true);
    const [sendingCodes, setSendingCodes] = useState(false);
    const [verifying, setVerifying] = useState(false);

    const loadElectors = useCallback(async (uuid) => {
        if (!uuid) {
            setElectors([]);
            setLoading(false);
            return;
        }
        setLoading(true);
        try {
            const response = await electorsApi.getAll(uuid, {
                per_page: 20,
                search: search || undefined,
                has_voted: status === 'all' ? undefined : status === 'voted',
            });
            setElectors(response.data?.data ?? []);
            setSelectedIds(new Set());
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Impossible de charger les électeurs.');
            setElectors([]);
        } finally {
            setLoading(false);
        }
    }, [search, status]);

    useEffect(() => {
        staffApi.getMyElections()
            .then((response) => setElections(response.data?.data ?? []))
            .catch(() => toast.error('Impossible de charger vos élections.'));
    }, []);

    useEffect(() => {
        loadElectors(electionUuid);
    }, [electionUuid, loadElectors]);

    const currentElection = useMemo(
        () => elections.find((election) => election.uuid === electionUuid),
        [elections, electionUuid]
    );

    const toggleSelect = (uuid) => {
        setSelectedIds((previous) => {
            const next = new Set(previous);
            if (next.has(uuid)) next.delete(uuid);
            else next.add(uuid);
            return next;
        });
    };

    const toggleSelectAll = () => {
        setSelectedIds((previous) => previous.size === electors.length
            ? new Set()
            : new Set(electors.map((elector) => elector.uuid)));
    };

    const handleVerifySelected = async () => {
        if (!electionUuid || selectedIds.size === 0) return;
        setVerifying(true);
        try {
            const response = await electorsApi.verifyBulk(electionUuid, Array.from(selectedIds));
            toast.success(response.data?.message ?? 'Électeurs vérifiés avec succès.');
            setSelectedIds(new Set());
            loadElectors(electionUuid);
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Erreur lors de la vérification.');
        } finally {
            setVerifying(false);
        }
    };

    const handleSendVoterCodes = async () => {
        if (!currentElection) return;
        if (currentElection.election_mode !== 'private') {
            toast.error('Cette élection n’est pas privée — aucun code à envoyer.');
            return;
        }
        const targetUuids = selectedIds.size > 0 ? Array.from(selectedIds) : null;
        const label = targetUuids ? `${targetUuids.length} électeur(s) sélectionné(s)` : 'tous les électeurs actifs';
        if (!window.confirm(`Envoyer le code d’accès à ${label} ?`)) return;

        setSendingCodes(true);
        try {
            const response = await electorsApi.sendVoterCodes(electionUuid, targetUuids);
            toast.success(response.data?.message ?? 'Codes envoyés avec succès.');
            setSelectedIds(new Set());
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Erreur lors de l’envoi des codes.');
        } finally {
            setSendingCodes(false);
        }
    };

    const handleDelete = async (elector) => {
        if (!window.confirm(`Supprimer ${elector.full_name} ?`)) return;
        try {
            await electorsApi.delete(electionUuid, elector.uuid);
            toast.success('Électeur supprimé.');
            loadElectors(electionUuid);
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Erreur lors de la suppression.');
        }
    };

    const handleImport = () => {
        if (!electionUuid) {
            toast.error('Sélectionnez une élection avant d’importer.');
            return;
        }
        const input = document.createElement('input');
        input.type = 'file';
        input.accept = '.xlsx,.xls,.csv';
        input.onchange = async (event) => {
            const file = event.target.files?.[0];
            if (!file) return;
            try {
                await electorsApi.import(electionUuid, file);
                toast.success('Import des électeurs lancé.');
                loadElectors(electionUuid);
            } catch (error) {
                toast.error(error.response?.data?.message ?? 'Erreur lors de l’import.');
            }
        };
        input.click();
    };

    return (
        <div className="space-y-6 p-2">
            <header className="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
                <div>
                    <h1 className="text-2xl font-semibold text-dark">Gestion des Électeurs</h1>
                    <p className="mt-1 text-sm text-gray">Électeurs de vos scrutins assignés</p>
                </div>
                <div className="flex gap-3">
                    <button type="button" onClick={handleImport} className="flex items-center gap-2 rounded-md border border-gray-300 bg-white px-4 py-3 font-medium">
                        <Upload size={16} /> Importer
                    </button>
                    <button type="button" disabled={!electionUuid} onClick={() => { setSelected(null); setModalOpen(true); }} className="btn-primary flex items-center gap-2 disabled:opacity-50">
                        <Plus size={16} /> Ajouter
                    </button>
                </div>
            </header>

            <div className="flex flex-col gap-3 rounded-md bg-white p-5 shadow md:flex-row"><TextInput value={search} onChange={(event) => setSearch(event.target.value)} iconLeft={Search} placeholder="Rechercher par nom ou email..." className="w-full" /><select value={electionUuid} onChange={(event) => setElectionUuid(event.target.value)} className="input w-full md:w-80"><option value="">Sélectionner une élection</option>{elections.map((election) => <option key={election.uuid} value={election.uuid}>{election.title}</option>)}</select><select value={status} onChange={(event) => setStatus(event.target.value)} className="input w-full md:w-40"><option value="all">Tous</option><option value="voted">Voté</option><option value="not_voted">Non voté</option></select></div>

            {selectedIds.size > 0 && <div className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800"><span className="inline-flex items-center gap-2"><ShieldCheck size={16} /> {selectedIds.size} électeur(s) sélectionné(s)</span><button type="button" onClick={handleVerifySelected} disabled={verifying} className="flex items-center gap-2 rounded-md bg-blue-600 px-4 py-2 font-medium text-white disabled:opacity-50">{verifying ? <Loader2 size={14} className="animate-spin" /> : <ShieldCheck size={14} />} Vérifier la sélection</button></div>}

            {currentElection?.election_mode === 'private' && <div className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800"><span className="inline-flex items-center gap-2"><Mail size={16} /> Code d’accès : <strong className="font-mono">{currentElection.voter_code || 'Indisponible'}</strong></span><button type="button" onClick={handleSendVoterCodes} disabled={sendingCodes} className="flex items-center gap-2 rounded-md bg-blue-600 px-4 py-2 font-medium text-white disabled:opacity-50">{sendingCodes ? <Loader2 size={14} className="animate-spin" /> : <Mail size={14} />} {selectedIds.size > 0 ? `Envoyer à ${selectedIds.size} sélectionné(s)` : 'Envoyer à tous les électeurs'}</button></div>}

            <div className="overflow-x-auto rounded-md bg-white shadow"><table className="w-full min-w-205 text-sm"><thead className="bg-gray-light text-left text-xs uppercase"><tr><th className="w-10 px-4 py-3"><button type="button" onClick={toggleSelectAll} title="Tout sélectionner" className="text-gray hover:text-primary">{selectedIds.size === electors.length && electors.length > 0 ? <CheckSquare size={16} /> : <Square size={16} />}</button></th><th className="px-4 py-3">Nom complet</th><th className="px-4 py-3">Email</th><th className="px-4 py-3">Statut</th><th className="px-4 py-3">Vérification</th><th className="px-4 py-3 text-center">Actions</th></tr></thead><tbody>{loading ? <tr><td colSpan="6" className="py-16 text-center"><FadeLoader color="#1e40af" cssOverride={{ margin: '0 auto' }} /></td></tr> : electors.length === 0 ? <tr><td colSpan="6" className="py-16 text-center text-gray">{electionUuid ? 'Aucun électeur trouvé.' : 'Sélectionnez une élection.'}</td></tr> : electors.map((elector) => <tr key={elector.uuid} className="border-t border-gray-light hover:bg-gray-50"><td className="px-4 py-3"><button type="button" onClick={() => toggleSelect(elector.uuid)} title="Sélectionner" className="text-gray hover:text-primary">{selectedIds.has(elector.uuid) ? <CheckSquare size={16} className="text-primary" /> : <Square size={16} />}</button></td><td className="px-4 py-3 font-medium">{elector.full_name}</td><td className="px-4 py-3 text-gray">{elector.email || '—'}</td><td className="px-4 py-3"><VoteBadge hasVoted={elector.has_voted} /></td><td className="px-4 py-3">{elector.verification_status === 'verified' ? <span className="text-blue-700">Vérifié</span> : <span className="text-gray">Non vérifié</span>}</td><td className="px-4 py-3"><div className="flex justify-center gap-2"><button type="button" title="Modifier" onClick={() => { setSelected(elector); setModalOpen(true); }} className="p-1.5 hover:text-primary"><Edit2 size={15} /></button><button type="button" title="Supprimer" onClick={() => handleDelete(elector)} className="p-1.5 text-red-500"><Trash2 size={15} /></button></div></td></tr>)}</tbody></table></div>

            {modalOpen && <ElecteursModal data={selected} elections={currentElection ? [currentElection] : []} onClose={() => setModalOpen(false)} onSuccess={(message) => { toast.success(message); setModalOpen(false); loadElectors(electionUuid); }} onError={(message) => toast.error(message)} />}
        </div>
    );
}
