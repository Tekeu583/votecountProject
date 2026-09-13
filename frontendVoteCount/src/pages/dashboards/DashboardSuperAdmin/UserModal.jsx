import { useState } from 'react';
import PropTypes from 'prop-types';
import TextInput from '@components/ui/TextInput';
import { User, Mail, LockKeyhole, X } from 'lucide-react';

export default function UserModal({ data, onClose, onSave }) {
    const ROLES = [
        ['super_admin', 'Super Admin'],
        ['admin', 'Admin'],
        ['organization_owner', "Propriétaire d'organisation"],
        ['election_manager', "Gestionnaire d'élection"],
        ['jury', 'Jury'],
        ['observer', 'Observateur'],
        ['candidat', 'Candidat'],
        ['voter', 'Electeur'],
        ['user', 'User'],
    ];
    const [form, setForm] = useState({
        first_name: data?.first_name || '',
        last_name: data?.last_name || '',
        email: data?.email || '',
        password: '',
        password_confirmation: '',
        // GET /users renvoie les noms des rôles, mais accepte aussi les objets
        // Spatie pour rester compatible avec d'anciennes réponses.
        roles: (data?.roles ?? []).map((role) => typeof role === 'string' ? role : role.name),
        status: data?.status || 'active',
    });

    const handleSubmit = (e) => {
        e.preventDefault();

        if (!form.first_name.trim() || !form.last_name.trim() || !form.email.trim()) {
            return;
        }
        if (!data && !form.password) {
            return; // mot de passe obligatoire à la création
        }
        if (form.password && form.password !== form.password_confirmation) {
            return;
        }

        // En édition, un mot de passe vide doit être omis (sinon 422 :
        // min:8 sur une chaîne vide n'est pas exempté par "nullable").
        const payload = { ...form };
        if (!payload.password) {
            delete payload.password;
            delete payload.password_confirmation;
        }

        payload.roles = form.roles;
        delete payload.role;
        onSave(payload);
        onClose();
    };

    return (
        <div className="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
            <div className="bg-white w-full max-w-md rounded shadow">

                {/* HEADER */}
                <div className="flex justify-between p-4">
                    <h2 className="font-semibold">
                        {data ? 'Modifier' : 'Créer'} utilisateur
                    </h2>
                    <button onClick={onClose}>
                        <X />
                    </button>
                </div>

                {/* FORM */}
                <form onSubmit={handleSubmit} className="p-4 space-y-3">

                    <TextInput
                        placeholder="Prénom"
                        className="w-full"
                        value={form.first_name}
                        iconLeft={User}
                        onChange={(e) => setForm({ ...form, first_name: e.target.value })}
                    />

                    <TextInput
                        placeholder="Nom"
                        className="w-full"
                        value={form.last_name}
                        iconLeft={User}
                        onChange={(e) => setForm({ ...form, last_name: e.target.value })}
                    />

                    <TextInput
                        placeholder="Email"
                        className="w-full"
                        value={form.email}
                        iconLeft={Mail}
                        onChange={(e) => setForm({ ...form, email: e.target.value })}
                    />
                    <TextInput
                        placeholder="Mot de passe"
                        className="w-full"
                        value={form.password}
                        iconLeft={LockKeyhole}
                        onChange={(e) => setForm({ ...form, password: e.target.value })}
                    />
                    <TextInput
                        placeholder="Confirmer mot de passe"
                        className="w-full"
                        value={form.password_confirmation}
                        iconLeft={LockKeyhole}
                        onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })}
                    />
                    <label className="block text-sm font-medium text-gray-600" htmlFor="user-roles">
                        Rôles
                    </label>
                    <fieldset className="grid grid-cols-1 sm:grid-cols-2 gap-2 border border-gray-200 rounded p-3">
                        <legend className="sr-only">Sélection des rôles</legend>
                        {ROLES.map(([role, label]) => (
                            <label key={role} className="flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    value={role}
                                    checked={form.roles.includes(role)}
                                    onChange={(e) => setForm({
                                        ...form,
                                        roles: e.target.checked
                                            ? [...new Set([...form.roles, role])]
                                            : form.roles.filter((selectedRole) => selectedRole !== role),
                                    })}
                                    className="h-4 w-4 accent-[var(--color-primary)]"
                                />
                                <span className="text-sm capitalize">{label}</span>
                            </label>
                        ))}
                    </fieldset>

                    <select
                        className="input w-full"
                        value={form.status}
                        onChange={(e) => setForm({ ...form, status: e.target.value })}
                    >
                        <option value="active">Actif</option>
                        <option value="inactive">Inactif</option>
                        <option value="suspended">Suspendu</option>
                    </select>
                    <button className="btn-primary w-full">
                        Enregistrer
                    </button>
                </form>
            </div>
        </div>
    );
}

UserModal.propTypes = {
    data: PropTypes.shape({
        first_name: PropTypes.string,
        last_name: PropTypes.string,
        email: PropTypes.string,
        roles: PropTypes.arrayOf(PropTypes.oneOfType([
            PropTypes.string,
            PropTypes.shape({ name: PropTypes.string }),
        ])),
        status: PropTypes.string,
    }),
    onClose: PropTypes.func.isRequired,
    onSave: PropTypes.func.isRequired,
};

UserModal.defaultProps = {
    data: null,
};

