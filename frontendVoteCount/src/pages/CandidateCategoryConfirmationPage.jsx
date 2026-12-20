import { useEffect, useState } from 'react';
import { useParams, useSearchParams } from 'react-router-dom';
import { CheckCircle, RefreshCw } from 'lucide-react';
import toast from 'react-hot-toast';
import { candidateApplicationsApi } from '@services/api';

export default function CandidateCategoryConfirmationPage() {
    const { electionUuid, applicationUuid } = useParams();
    const [searchParams] = useSearchParams();
    const token = searchParams.get('token') ?? '';
    const [proposal, setProposal] = useState(null);
    const [selectedCategoryUuid, setSelectedCategoryUuid] = useState('');
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);
    const [finished, setFinished] = useState(false);

    useEffect(() => {
        const loadProposal = async () => {
            try {
                const response = await candidateApplicationsApi.getCategoryProposal(electionUuid, applicationUuid, token);
                setProposal(response.data?.data ?? null);
            } catch (error) {
                toast.error(error.response?.data?.message ?? 'Ce lien de confirmation est invalide ou expiré.');
            } finally {
                setLoading(false);
            }
        };
        loadProposal();
    }, [electionUuid, applicationUuid, token]);

    const respond = async (decision) => {
        setSubmitting(true);
        try {
            await candidateApplicationsApi.respondToCategoryProposal(electionUuid, applicationUuid, {
                token,
                decision,
                ...(decision === 'change' ? { category_uuid: selectedCategoryUuid } : {}),
            });
            setFinished(true);
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Impossible d’enregistrer votre réponse.');
        } finally {
            setSubmitting(false);
        }
    };

    if (loading) {
        return <div className="min-h-screen flex items-center justify-center text-gray-600">Chargement de la proposition…</div>;
    }

    if (finished) {
        return (
            <div className="min-h-screen bg-gray-50 flex items-center justify-center px-4">
                <div className="max-w-xl w-full rounded-2xl bg-white p-8 text-center shadow-lg">
                    <CheckCircle className="mx-auto mb-4 text-green-600" size={48} />
                    <h1 className="text-2xl font-bold text-gray-900">Votre réponse a été envoyée</h1>
                    <p className="mt-3 text-gray-600">L’organisateur poursuivra le traitement de votre candidature.</p>
                </div>
            </div>
        );
    }

    if (!proposal) {
        return (
            <div className="min-h-screen bg-gray-50 flex items-center justify-center px-4">
                <div className="max-w-xl w-full rounded-2xl bg-white p-8 text-center shadow-lg">
                    <h1 className="text-2xl font-bold text-gray-900">Proposition indisponible</h1>
                    <p className="mt-3 text-gray-600">Ce lien a peut-être expiré ou a déjà été utilisé. Contactez l’organisateur pour recevoir une nouvelle proposition.</p>
                </div>
            </div>
        );
    }

    return (
        <div className="min-h-screen bg-gray-50 flex items-center justify-center px-4 py-12">
            <div className="max-w-xl w-full rounded-2xl bg-white p-8 shadow-lg">
                <div className="mb-6 text-center">
                    <h1 className="text-2xl font-bold text-gray-900">Confirmation de catégorie</h1>
                    <p className="mt-2 text-gray-600">
                        Pour votre candidature à « {proposal.election_title} », l’organisateur propose la catégorie
                        {' '}<strong>{proposal.proposed_category.name}</strong>.
                    </p>
                </div>
                <button
                    type="button"
                    onClick={() => respond('accept')}
                    disabled={submitting}
                    className="w-full rounded-xl bg-green-700 px-4 py-3 font-semibold text-white disabled:opacity-50"
                >
                    Confirmer cette catégorie
                </button>
                <div className="mt-6 border-t border-gray-200 pt-6">
                    <label htmlFor="alternative-category" className="mb-2 block text-sm font-medium text-gray-700">
                        Ou choisir une autre catégorie
                    </label>
                    <select
                        id="alternative-category"
                        value={selectedCategoryUuid}
                        onChange={event => setSelectedCategoryUuid(event.target.value)}
                        className="w-full rounded-xl border border-gray-200 px-4 py-3"
                    >
                        <option value="">Choisir une catégorie</option>
                        {proposal.categories
                            .filter(category => category.uuid !== proposal.proposed_category.uuid)
                            .map(category => <option key={category.uuid} value={category.uuid}>{category.name}</option>)}
                    </select>
                    <button
                        type="button"
                        onClick={() => respond('change')}
                        disabled={submitting || !selectedCategoryUuid}
                        className="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-xl border border-blue-700 px-4 py-3 font-semibold text-blue-700 disabled:opacity-50"
                    >
                        <RefreshCw size={16} /> Demander cette catégorie
                    </button>
                    <p className="mt-3 text-sm text-gray-500">Votre choix devra être validé par l’organisateur avant l’approbation finale.</p>
                </div>
            </div>
        </div>
    );
}
