import { useEffect, useState } from 'react';
import { CheckCircle, Mail } from 'lucide-react';
import toast from 'react-hot-toast';
import { candidateApplicationsApi, electionsApi } from '@services/api';

export default function CategoryApprovalAction({ application, election, onApprove, onRefresh }) {
    const [categories, setCategories] = useState([]);
    const [categoryUuid, setCategoryUuid] = useState(application.proposed_category?.uuid ?? '');
    const [loading, setLoading] = useState(false);
    const [categoriesLoaded, setCategoriesLoaded] = useState(false);

    useEffect(() => {
        setCategoryUuid(application.proposed_category?.uuid ?? '');
    }, [application.proposed_category?.uuid]);

    useEffect(() => {
        if (!election?.has_categories || application.application_status !== 'pending') return;
        setCategoriesLoaded(false);
        electionsApi.getCategories(election.uuid)
            .then(response => setCategories(response.data?.data ?? []))
            .catch(() => {
                setCategories([]);
                toast.error('Impossible de charger les catégories de cette élection.');
            })
            .finally(() => setCategoriesLoaded(true));
    }, [election?.uuid, election?.has_categories, application.application_status]);

    const sendProposal = async () => {
        if (!categoryUuid) return;
        setLoading(true);
        try {
            await candidateApplicationsApi.proposeCategory(election.uuid, application.uuid, categoryUuid);
            toast.success('La proposition a été envoyée au candidat par email.');
            onRefresh();
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Impossible d’envoyer la proposition.');
        } finally {
            setLoading(false);
        }
    };

    if (application.application_status !== 'pending') return <span className="text-xs text-gray-400">Traitée</span>;

    if (!election?.has_categories) {
        return (
            <button type="button" onClick={onApprove} title="Approuver la candidature" className="p-1.5 rounded text-green-600 hover:bg-green-50">
                <CheckCircle size={16} />
            </button>
        );
    }

    if (!categoriesLoaded) return <span className="text-xs text-gray-500">Chargement des catégories…</span>;

    const candidateWaiting = application.category_confirmation_status === 'awaiting_candidate';

    const candidateRequestedCategory = application.category_confirmation_status === 'change_requested'
        ? application.proposed_category
        : null;
    const selectedIsCandidateChoice = candidateRequestedCategory?.uuid === categoryUuid
        && categories.some(category => category.uuid === categoryUuid);
    const hasCurrentCategory = Boolean(application.category)
        && categories.some(category => category.uuid === application.category.uuid);

    if (hasCurrentCategory && !candidateRequestedCategory) {
        return (
            <div className="flex flex-col items-center gap-1">
                <span className="text-xs text-gray-500">{application.category.name}</span>
                <button type="button" onClick={onApprove} title="Approuver avec la catégorie choisie par le candidat" className="p-1.5 rounded text-green-600 hover:bg-green-50">
                    <CheckCircle size={16} />
                </button>
            </div>
        );
    }

    return (
        <div className="flex min-w-52 flex-col gap-2">
            <span className="text-xs text-gray-600">
                {candidateWaiting
                    ? `Proposition envoyée : ${application.proposed_category?.name ?? 'catégorie supprimée'}. Vous pouvez la renvoyer ou en proposer une autre.`
                    : candidateRequestedCategory
                    ? `Le candidat propose : ${candidateRequestedCategory.name}`
                    : 'La catégorie choisie n’est plus disponible. Choisissez une catégorie active.'}
            </span>
            <select
                aria-label={`Catégorie pour ${application.full_name}`}
                value={categoryUuid}
                onChange={event => setCategoryUuid(event.target.value)}
                className="rounded border border-gray-200 px-2 py-1.5 text-xs"
            >
                <option value="">Choisir une catégorie</option>
                {categories.map(category => (
                    <option key={category.uuid} value={category.uuid}>{category.name}</option>
                ))}
            </select>
            {candidateWaiting ? (
                <button type="button" onClick={sendProposal} disabled={!categoryUuid || loading || categories.length === 0} className="inline-flex items-center justify-center gap-1 rounded bg-blue-50 px-2 py-1.5 text-xs font-medium text-blue-700 disabled:opacity-50">
                    <Mail size={13} /> Renvoyer la proposition
                </button>
            ) : candidateRequestedCategory && selectedIsCandidateChoice ? (
                <button type="button" onClick={onApprove} className="rounded bg-green-50 px-2 py-1.5 text-xs font-medium text-green-700">
                    Valider et approuver
                </button>
            ) : (
                <button
                    type="button"
                    onClick={sendProposal}
                    disabled={!categoryUuid || loading || categories.length === 0}
                    className="inline-flex items-center justify-center gap-1 rounded bg-blue-50 px-2 py-1.5 text-xs font-medium text-blue-700 disabled:opacity-50"
                >
                    <Mail size={13} /> Proposer au candidat
                </button>
            )}
            {candidateRequestedCategory && !selectedIsCandidateChoice && categoryUuid && (
                <button type="button" onClick={sendProposal} disabled={loading} className="text-xs text-blue-700 underline disabled:opacity-50">
                    Proposer plutôt cette catégorie
                </button>
            )}
        </div>
    );
}
