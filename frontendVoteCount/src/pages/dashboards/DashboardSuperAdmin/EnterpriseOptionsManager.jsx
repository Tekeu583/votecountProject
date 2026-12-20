import { useEffect, useState } from 'react';
import { Edit2, Loader2, Plus, Trash, X } from 'lucide-react';
import toast from 'react-hot-toast';
import { plansApi } from '@services/api';

const EMPTY_FORM = {
    name: '',
    description: '',
    pricing_type: 'fixed',
    price: '',
    unit_label: '',
    max_quantity: 1,
    quota_key: '',
    quota_increment: 0,
    is_active: true,
    sort_order: 0,
};

const formatPrice = (amount) => `${Number(amount).toLocaleString('fr-FR')} XAF`;

function OptionForm({ option, onClose, onSaved }) {
    const [form, setForm] = useState(() => option ? { ...option, quota_key: option.quota_key ?? '', unit_label: option.unit_label ?? '' } : EMPTY_FORM);
    const [saving, setSaving] = useState(false);
    const change = (key, value) => setForm((current) => ({ ...current, [key]: value }));

    const submit = async (event) => {
        event.preventDefault();
        setSaving(true);
        const payload = {
            ...form,
            price: Number(form.price),
            max_quantity: form.pricing_type === 'fixed' ? 1 : Number(form.max_quantity),
            quota_increment: form.quota_key ? Number(form.quota_increment) : 0,
            sort_order: Number(form.sort_order),
        };
        try {
            if (option) await plansApi.updateEnterpriseOption(option.uuid, payload);
            else await plansApi.createEnterpriseOption(payload);
            toast.success(option ? 'Option mise à jour' : 'Option créée');
            onSaved();
        } catch (error) {
            const validationMessage = Object.values(error.response?.data?.errors ?? {})[0]?.[0];
            toast.error(validationMessage ?? error.response?.data?.message ?? 'Impossible d’enregistrer l’option');
        } finally {
            setSaving(false);
        }
    };

    const fieldClass = 'w-full rounded border border-gray-300 px-3 py-2 text-sm';

    return (
        <div className="fixed inset-0 z-[90] flex items-center justify-center bg-black/50 p-3">
            <form onSubmit={submit} className="max-h-[90vh] w-full max-w-xl space-y-4 overflow-y-auto rounded-xl bg-white p-5 shadow-xl sm:p-6">
                <div className="flex items-center justify-between">
                    <h3 className="text-lg font-semibold">{option ? 'Modifier l’option' : 'Ajouter une option'}</h3>
                    <button type="button" onClick={onClose} aria-label="Fermer"><X size={20} /></button>
                </div>
                <label className="block text-sm">Nom
                    <input required maxLength={120} className={fieldClass} value={form.name} onChange={(e) => change('name', e.target.value)} />
                </label>
                <label className="block text-sm">Description
                    <textarea className={fieldClass} rows={2} value={form.description ?? ''} onChange={(e) => change('description', e.target.value)} />
                </label>
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="block text-sm">Type de tarification
                        <select className={fieldClass} value={form.pricing_type} onChange={(e) => change('pricing_type', e.target.value)}>
                            <option value="fixed">Forfait fixe</option>
                            <option value="per_unit">Prix par unité</option>
                        </select>
                    </label>
                    <label className="block text-sm">Prix (XAF)
                        <input required min="0" type="number" className={fieldClass} value={form.price} onChange={(e) => change('price', e.target.value)} />
                    </label>
                </div>
                {form.pricing_type === 'per_unit' && (
                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="block text-sm">Unité facturée
                            <input required maxLength={60} placeholder="par tranche de 10 Go / 30 jours" className={fieldClass} value={form.unit_label} onChange={(e) => change('unit_label', e.target.value)} />
                        </label>
                        <label className="block text-sm">Quantité maximale
                            <input required min="1" type="number" className={fieldClass} value={form.max_quantity} onChange={(e) => change('max_quantity', e.target.value)} />
                        </label>
                    </div>
                )}
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="block text-sm">Effet sur un quota (facultatif)
                        <select className={fieldClass} value={form.quota_key} onChange={(e) => change('quota_key', e.target.value)}>
                            <option value="">Aucun quota</option>
                            <option value="max_storage_gb">Augmenter le stockage</option>
                        </select>
                    </label>
                    {form.quota_key && (
                        <label className="block text-sm">Go ajoutés par unité
                            <input min="1" type="number" className={fieldClass} value={form.quota_increment} onChange={(e) => change('quota_increment', e.target.value)} />
                        </label>
                    )}
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="block text-sm">Ordre d’affichage
                        <input min="0" type="number" className={fieldClass} value={form.sort_order} onChange={(e) => change('sort_order', e.target.value)} />
                    </label>
                    <label className="flex items-center gap-2 pt-6 text-sm">
                        <input type="checkbox" checked={Boolean(form.is_active)} onChange={(e) => change('is_active', e.target.checked)} />
                        Afficher dans le configurateur
                    </label>
                </div>
                <div className="flex justify-end gap-3 border-t pt-4">
                    <button type="button" onClick={onClose} className="btn-secondary">Annuler</button>
                    <button type="submit" disabled={saving} className="btn-primary flex items-center gap-2 disabled:opacity-60">
                        {saving && <Loader2 size={15} className="animate-spin" />}
                        Enregistrer
                    </button>
                </div>
            </form>
        </div>
    );
}

export default function EnterpriseOptionsManager({ onClose }) {
    const [options, setOptions] = useState([]);
    const [loading, setLoading] = useState(true);
    const [editing, setEditing] = useState(undefined);

    const loadOptions = async () => {
        setLoading(true);
        try {
            const response = await plansApi.getEnterpriseOptionSettings();
            setOptions(response.data?.data ?? []);
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Impossible de charger les options');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => { loadOptions(); }, []);

    const removeOption = async (option) => {
        if (!window.confirm(`Supprimer l’option « ${option.name} » ?`)) return;
        try {
            await plansApi.deleteEnterpriseOption(option.uuid);
            toast.success('Option supprimée');
            loadOptions();
        } catch (error) {
            toast.error(error.response?.data?.message ?? 'Impossible de supprimer cette option');
        }
    };

    return (
        <div className="fixed inset-0 z-[80] flex items-center justify-center bg-black/50 p-3 sm:p-5">
            <div className="flex max-h-[92vh] w-full max-w-3xl flex-col rounded-xl bg-white shadow-2xl">
                <header className="flex items-center justify-between gap-4 border-b p-5 sm:p-6">
                    <div>
                        <h2 className="text-xl font-bold">Options du forfait Entreprise</h2>
                        <p className="mt-1 text-sm text-gray-500">Gérez les options et les tarifs proposés dans le configurateur.</p>
                    </div>
                    <button onClick={onClose} aria-label="Fermer"><X size={20} /></button>
                </header>
                <div className="flex-1 space-y-3 overflow-y-auto p-5 sm:p-6">
                    {loading ? <div className="flex justify-center p-10"><Loader2 className="animate-spin" /></div> : options.length === 0 ? (
                        <p className="py-8 text-center text-sm text-gray-500">Aucune option. Ajoutez-en une pour commencer.</p>
                    ) : options.map((option) => (
                        <article key={option.uuid} className="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h3 className="font-semibold">{option.name}</h3>
                                    <span className={`rounded-full px-2 py-0.5 text-xs ${option.is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'}`}>
                                        {option.is_active ? 'Active' : 'Masquée'}
                                    </span>
                                </div>
                                {option.description && <p className="mt-1 text-sm text-gray-500">{option.description}</p>}
                                <p className="mt-1 text-sm font-medium text-[var(--color-primary)]">
                                    {formatPrice(option.price)}{option.pricing_type === 'per_unit' ? ` ${option.unit_label}` : ' / 30 jours'}
                                </p>
                            </div>
                            <div className="flex shrink-0 gap-2">
                                <button onClick={() => setEditing(option)} className="btn-secondary flex items-center gap-2"><Edit2 size={14} /> Modifier</button>
                                <button onClick={() => removeOption(option)} aria-label={`Supprimer ${option.name}`} className="rounded border border-red-200 px-3 text-red-600 hover:bg-red-50"><Trash size={15} /></button>
                            </div>
                        </article>
                    ))}
                </div>
                <footer className="flex justify-between border-t p-5 sm:p-6">
                    <button onClick={() => setEditing(null)} className="btn-primary flex items-center gap-2"><Plus size={16} /> Ajouter une option</button>
                    <button onClick={onClose} className="btn-secondary">Fermer</button>
                </footer>
            </div>
            {editing !== undefined && <OptionForm option={editing} onClose={() => setEditing(undefined)} onSaved={() => { setEditing(undefined); loadOptions(); }} />}
        </div>
    );
}
