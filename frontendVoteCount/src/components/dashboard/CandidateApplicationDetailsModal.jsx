import { useEffect, useState } from 'react';
import { FileText, X } from 'lucide-react';
import { candidateApplicationsApi } from '@services/api';

export default function CandidateApplicationDetailsModal({ application, onClose }) {
  const [identityUrl, setIdentityUrl] = useState('');
  const [loading, setLoading] = useState(Boolean(application?.has_identity_document));
  const [documentError, setDocumentError] = useState('');

  useEffect(() => {
    if (!application?.has_identity_document || !application?.election?.uuid) {
      setLoading(false);
      return undefined;
    }

    let active = true;
    let objectUrl;
    candidateApplicationsApi.getDocument(application.election.uuid, application.uuid, 'identity')
      .then((response) => {
        objectUrl = URL.createObjectURL(response.data);
        if (active) setIdentityUrl(objectUrl);
        else URL.revokeObjectURL(objectUrl);
      })
      .catch(() => {
        if (active) setDocumentError('Impossible de charger la pièce d’identité.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [application]);

  if (!application) return null;

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" role="presentation" onMouseDown={(event) => event.target === event.currentTarget && onClose()}>
      <section className="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded-xl bg-white shadow-xl" role="dialog" aria-modal="true" aria-labelledby="application-details-title">
        <header className="sticky top-0 z-10 flex items-center justify-between border-b bg-white px-5 py-4">
          <div>
            <h2 id="application-details-title" className="text-lg font-semibold text-gray-900">Dossier de candidature</h2>
            <p className="text-sm text-gray-500">{application.full_name}</p>
          </div>
          <button type="button" onClick={onClose} aria-label="Fermer" className="rounded p-2 text-gray-500 hover:bg-gray-100"><X size={20} /></button>
        </header>

        <div className="grid gap-5 p-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
          <div className="space-y-4">
            {application.photo && <img src={application.photo} alt={`Photo de ${application.full_name}`} className="max-h-72 w-full rounded-lg bg-gray-50 object-contain" />}
            <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-2 text-sm">
              <dt className="font-medium text-gray-500">Élection</dt><dd>{application.election?.title ?? '—'}</dd>
              <dt className="font-medium text-gray-500">Email</dt><dd className="break-all">{application.email}</dd>
              <dt className="font-medium text-gray-500">Téléphone</dt><dd>{application.phone || '—'}</dd>
              <dt className="font-medium text-gray-500">Genre</dt><dd>{application.gender || '—'}</dd>
              <dt className="font-medium text-gray-500">Catégorie</dt><dd>{application.category?.name ?? application.proposed_category?.name ?? '—'}</dd>
              <dt className="font-medium text-gray-500">Statut</dt><dd>{application.status_label ?? application.application_status}</dd>
            </dl>
            {application.slogan && <div><h3 className="mb-1 text-sm font-semibold">Slogan</h3><p className="whitespace-pre-wrap text-sm text-gray-700">{application.slogan}</p></div>}
            {application.bio && <div><h3 className="mb-1 text-sm font-semibold">Biographie</h3><p className="whitespace-pre-wrap text-sm text-gray-700">{application.bio}</p></div>}
            {application.manifesto && <div><h3 className="mb-1 text-sm font-semibold">Programme / motivation</h3><p className="whitespace-pre-wrap text-sm text-gray-700">{application.manifesto}</p></div>}
          </div>

          <div>
            <h3 className="mb-2 flex items-center gap-2 text-sm font-semibold"><FileText size={17} /> Pièce d’identité</h3>
            {!application.has_identity_document && <p className="rounded-lg bg-gray-50 p-4 text-sm text-gray-500">Aucune pièce d’identité jointe.</p>}
            {loading && <p className="rounded-lg bg-gray-50 p-4 text-sm text-gray-500">Chargement du document…</p>}
            {documentError && <p role="alert" className="rounded-lg bg-red-50 p-4 text-sm text-red-700">{documentError}</p>}
            {identityUrl && <iframe title={`Pièce d’identité de ${application.full_name}`} src={identityUrl} className="h-[60vh] w-full rounded-lg border bg-gray-50" />}
          </div>
        </div>
      </section>
    </div>
  );
}
