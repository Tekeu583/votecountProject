import { X, LockKeyhole, CalendarDays, CheckCircle2 } from 'lucide-react';
import PropTypes from 'prop-types';
import { useNavigate } from 'react-router-dom';

const formatDate = (value) => value
    ? new Date(value).toLocaleDateString('fr-FR', { day: '2-digit', month: 'long', year: 'numeric' })
    : 'Date non définie';

export default function ElectionAccessModal({ item, onClose }) {
    const navigate = useNavigate();
    const election = item.election;
    const elector = item.elector;
    const alreadyVoted = elector?.has_voted;

    const openVoteAccess = () => {
        navigate('/vote', { state: { electionTitle: election.title } });
        onClose();
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" role="presentation" onMouseDown={onClose}>
            <div className="w-full max-w-lg rounded-2xl bg-white shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="election-modal-title" onMouseDown={(event) => event.stopPropagation()}>
                <div className="flex items-start justify-between border-b border-gray-100 p-6">
                    <div>
                        <p className="mb-1 text-xs font-semibold uppercase tracking-wider text-[var(--color-primary)]">Détail du scrutin</p>
                        <h2 id="election-modal-title" className="text-xl font-bold text-gray-900">{election.title}</h2>
                    </div>
                    <button type="button" onClick={onClose} className="rounded-lg p-2 text-gray-500 hover:bg-gray-100" aria-label="Fermer">
                        <X size={20} />
                    </button>
                </div>

                <div className="space-y-5 p-6">
                    <p className="text-sm leading-6 text-gray-600">{election.short_description || election.description || 'Participez à ce scrutin en utilisant votre code électeur.'}</p>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="rounded-xl bg-gray-50 p-4">
                            <CalendarDays size={18} className="mb-2 text-[var(--color-primary)]" />
                            <p className="text-xs text-gray-500">Début du scrutin</p>
                            <p className="mt-1 text-sm font-semibold text-gray-900">{formatDate(election.start_at)}</p>
                        </div>
                        <div className="rounded-xl bg-gray-50 p-4">
                            <CheckCircle2 size={18} className={alreadyVoted ? 'mb-2 text-green-600' : 'mb-2 text-gray-400'} />
                            <p className="text-xs text-gray-500">Votre participation</p>
                            <p className="mt-1 text-sm font-semibold text-gray-900">{alreadyVoted ? 'Vote déjà enregistré' : 'Vote non effectué'}</p>
                        </div>
                    </div>

                    {alreadyVoted ? (
                        <div className="rounded-xl bg-green-50 p-4 text-sm text-green-800">Votre vote a déjà été enregistré pour ce scrutin.</div>
                    ) : (
                        <button type="button" onClick={openVoteAccess} className="btn-primary flex w-full items-center justify-center gap-2 py-3">
                            <LockKeyhole size={18} /> Accéder au vote
                        </button>
                    )}
                </div>
            </div>
        </div>
    );
}

ElectionAccessModal.propTypes = {
    item: PropTypes.shape({
        election: PropTypes.shape({
            title: PropTypes.string.isRequired,
            short_description: PropTypes.string,
            description: PropTypes.string,
            start_at: PropTypes.string,
        }).isRequired,
        elector: PropTypes.shape({ has_voted: PropTypes.bool }),
    }).isRequired,
    onClose: PropTypes.func.isRequired,
};
