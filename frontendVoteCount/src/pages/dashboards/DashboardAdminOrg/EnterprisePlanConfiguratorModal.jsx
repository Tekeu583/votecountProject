import { useEffect, useMemo, useState } from 'react';
import { Check, Loader2, Minus, Plus, X } from 'lucide-react';
import toast from 'react-hot-toast';
import { plansApi } from '@services/api';

const EMPTY_OPTIONS = [];
const money = (amount, currency = 'XAF') =>
    `${Number(amount ?? 0).toLocaleString('fr-FR')} ${currency}`;
const quota = (value) => Number(value) === -1 ? 'illimité' : Number(value).toLocaleString('fr-FR');

export default function EnterprisePlanConfiguratorModal({ organization, configuration, onClose, onPlanCreated }) {
    const options = configuration?.options ?? EMPTY_OPTIONS;
    const base = configuration?.base_plan;
    const [quantities, setQuantities] = useState(() => Object.fromEntries(options.map((option) => [option.uuid, 0])));
    const [quote, setQuote] = useState(null);
    const [quoteLoading, setQuoteLoading] = useState(true);
    const [creating, setCreating] = useState(false);

    const selectedOptions = useMemo(
        () => options
            .map((option) => ({ uuid: option.uuid, quantity: Number(quantities[option.uuid] ?? 0) }))
            .filter((option) => option.quantity > 0),
        [options, quantities],
    );

    useEffect(() => {
        let active = true;
        const timer = setTimeout(async () => {
            setQuoteLoading(true);
            try {
                const response = await plansApi.quoteEnterprisePlan(organization.uuid, { options: selectedOptions });
                if (active) setQuote(response.data?.data ?? response.data);
            } catch (error) {
                if (active) {
                    setQuote(null);
                    toast.error(error.response?.data?.message ?? 'Le montant ne peut pas être calculé.');
                }
            } finally {
                if (active) setQuoteLoading(false);
            }
        }, 180);

        return () => {
            active = false;
            clearTimeout(timer);
        };
    }, [organization.uuid, selectedOptions]);

    const setQuantity = (option, nextQuantity) => {
        const quantity = Math.max(0, Math.min(option.max_quantity, Number(nextQuantity) || 0));
        setQuantities((current) => ({ ...current, [option.uuid]: quantity }));
    };

    const handleCreatePlan = async () => {
        setCreating(true);
        try {
            const response = await plansApi.createEnterprisePlan(organization.uuid, { options: selectedOptions });
            const result = response.data?.data ?? response.data;
            if (!result?.plan?.uuid) throw new Error('Le plan personnalisé n’a pas été créé.');
            onPlanCreated(result.plan);
            toast.success('Votre configuration est prête. Vous pouvez poursuivre vers le paiement.');
        } catch (error) {
            toast.error(error.response?.data?.message ?? error.message ?? 'Impossible de créer cette configuration.');
        } finally {
            setCreating(false);
        }
    };

    if (!base) return null;

    return (
        <div className="fixed inset-0 z-70 flex items-center justify-center bg-black/50 p-3 sm:p-5">
            <div className="flex max-h-[92vh] w-full max-w-3xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
                <header className="flex items-start justify-between gap-4  p-5 sm:p-6">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wide text-primary">Offre Entreprise</p>
                        <h2 className="mt-1 text-xl font-bold text-dark">Configurez votre abonnement</h2>
                        <p className="mt-1 text-sm text-gray">{organization.name} · Base {money(base.price, base.currency)} / {base.duration_days} jours</p>
                    </div>
                    <button onClick={onClose} aria-label="Fermer" className="rounded p-1 text-gray-500 hover:bg-gray-100">
                        <X size={20} />
                    </button>
                </header>

                <div className="flex-1 space-y-5 overflow-y-auto p-5 sm:p-6">
                    <div className="rounded-lg bg-blue-50 p-4 text-sm text-blue-900">
                        La base comprend {quota(base.max_elections)} élections, {quota(base.max_votes)} votes, {quota(base.max_candidates)} candidats et {base.max_storage_gb} Go de stockage, ainsi que les fonctionnalités standard. Vous pouvez ajouter les services ci-dessous.
                    </div>

                    <div className="space-y-3">
                        {options.map((option) => {
                            const quantity = Number(quantities[option.uuid] ?? 0);
                            const enabled = quantity > 0;
                            const isStorage = option.quota_key === 'max_storage_gb';
                            return (
                                <section key={option.uuid} className={`rounded-lg border p-4 transition ${enabled ? 'border-primary bg-blue-50/40' : 'border-gray-200'}`}>
                                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                        <div className="flex items-start gap-3">
                                            {option.pricing_type === 'fixed' ? (
                                                <input
                                                    type="checkbox"
                                                    checked={enabled}
                                                    onChange={(event) => setQuantity(option, event.target.checked ? 1 : 0)}
                                                    className="mt-1 h-4 w-4 accent-primary"
                                                />
                                            ) : (
                                                <div className="mt-0.5 flex h-5 w-5 items-center justify-center rounded-full bg-blue-100 text-primary">
                                                    <Plus size={13} />
                                                </div>
                                            )}
                                            <div>
                                                <h3 className="font-semibold text-dark">{option.name}</h3>
                                                {option.description && <p className="mt-1 text-sm text-gray">{option.description}</p>}
                                                <p className="mt-1 text-xs text-gray">
                                                    {money(option.price, base.currency)}{option.pricing_type === 'per_unit' ? ` ${option.unit_label}` : ' / 30 jours'}
                                                </p>
                                            </div>
                                        </div>

                                        {option.pricing_type === 'per_unit' && (
                                            <div className="flex shrink-0 items-center gap-2 sm:pl-4">
                                                <button type="button" onClick={() => setQuantity(option, quantity - 1)} disabled={quantity <= 0} aria-label={`Retirer ${option.name}`} className="rounded border p-2 disabled:opacity-40">
                                                    <Minus size={15} />
                                                </button>
                                                <input
                                                    type="number"
                                                    min="0"
                                                    max={option.max_quantity}
                                                    value={quantity}
                                                    onChange={(event) => setQuantity(option, event.target.value)}
                                                    aria-label={`Quantité ${option.name}`}
                                                    className="w-20 rounded border px-2 py-2 text-center"
                                                />
                                                <button type="button" onClick={() => setQuantity(option, quantity + 1)} disabled={quantity >= option.max_quantity} aria-label={`Ajouter ${option.name}`} className="rounded border p-2 disabled:opacity-40">
                                                    <Plus size={15} />
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                    {isStorage && (
                                        <p className="ml-7 mt-2 text-xs text-gray">
                                            Stockage total après ajout : {base.max_storage_gb + quantity * option.quota_increment} Go
                                        </p>
                                    )}
                                </section>
                            );
                        })}
                    </div>

                    <div className="rounded-lg border border-gray-200 p-4">
                        <h3 className="mb-3 font-semibold">Estimation pour {base.duration_days} jours</h3>
                        <div className="space-y-2 text-sm">
                            <div className="flex justify-between gap-4"><span>Base Entreprise</span><span>{money(quote?.base_price ?? base.price, base.currency)}</span></div>
                            {(quote?.items ?? []).map((item) => (
                                <div key={item.uuid} className="flex justify-between gap-4 text-gray-600">
                                    <span>{item.name}{item.quantity > 1 ? ` × ${item.quantity}` : ''}</span>
                                    <span>{money(item.subtotal, base.currency)}</span>
                                </div>
                            ))}
                            <div className="flex justify-between border-t pt-3 text-base font-bold text-primary">
                                <span>Total / {base.duration_days} jours</span>
                                {quoteLoading ? <Loader2 size={18} className="animate-spin" /> : <span>{money(quote?.total, base.currency)}</span>}
                            </div>
                        </div>
                    </div>
                    {quote?.already_subscribed && (
                        <div role="status" className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            Votre organisation possède déjà un abonnement actif avec cette configuration
                            {quote.matching_subscription?.end_at
                                ? ` jusqu’au ${new Date(quote.matching_subscription.end_at).toLocaleDateString('fr-FR')}`
                                : ''}. Modifiez au moins une option pour demander une autre offre.
                        </div>
                    )}
                    <p className="flex items-start gap-2 text-xs text-gray-500"><Check size={14} className="mt-0.5 shrink-0" />Le montant est recalculé par le serveur et sera confirmé avant le paiement.</p>
                </div>

                <footer className="flex flex-col-reverse gap-3  p-5 sm:flex-row sm:justify-end sm:p-6">
                    <button onClick={onClose} className="btn-secondary">Annuler</button>
                    <button onClick={handleCreatePlan} disabled={creating || quoteLoading || !quote || quote.already_subscribed} className="btn-primary flex items-center justify-center gap-2 disabled:opacity-50">
                        {creating ? <><Loader2 size={16} className="animate-spin" /> Préparation…</> : quote?.already_subscribed ? 'Configuration déjà active' : 'Continuer vers le paiement'}
                    </button>
                </footer>
            </div>
        </div>
    );
}
