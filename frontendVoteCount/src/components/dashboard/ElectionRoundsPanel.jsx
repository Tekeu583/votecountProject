
import { useCallback, useEffect, useRef, useState } from 'react';
import {
  CalendarDays,
  CheckCircle2,
  Clock3,
  Eye,
  Layers3,
  LoaderCircle,
  Users,
  X,
} from 'lucide-react';
import toast from 'react-hot-toast';
import { electionsApi } from '@services/api';

const STATUS_CONFIG = {
  scheduled: {
    label: 'Programmé',
    className: 'bg-amber-50 text-amber-700 ring-amber-200',
    icon: Clock3,
  },
  active: {
    label: 'En cours',
    className: 'bg-blue-50 text-blue-700 ring-blue-200',
    icon: Clock3,
  },
  in_progress: {
    label: 'En cours',
    className: 'bg-blue-50 text-blue-700 ring-blue-200',
    icon: Clock3,
  },
  completed: {
    label: 'Terminé',
    className: 'bg-green-50 text-green-700 ring-green-200',
    icon: CheckCircle2,
  },
  waiting_tiebreak: {
    label: 'Égalité à départager',
    className: 'bg-orange-50 text-orange-700 ring-orange-200',
    icon: Clock3,
  },
  cancelled: {
    label: 'Annulé',
    className: 'bg-red-50 text-red-700 ring-red-200',
    icon: X,
  },
};

const formatDate = (value) => {
  if (!value) return 'Date non définie';

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) return 'Date invalide';

  return new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(date);
};

export default function ElectionRoundsPanel({ electionUuid }) {
  const [rounds, setRounds] = useState([]);
  const [quotaValues, setQuotaValues] = useState({});
  const [loading, setLoading] = useState(false);
  const [busyRoundUuid, setBusyRoundUuid] = useState(null);

  const [tieRound, setTieRound] = useState(null);
  const [tieCandidateUuid, setTieCandidateUuid] = useState('');

  const requestIdRef = useRef(0);

  /**
   * Charge les tours de l'élection sélectionnée.
   */
  const load = useCallback(async () => {
    if (!electionUuid) {
      setRounds([]);
      setQuotaValues({});
      return;
    }

    const requestId = ++requestIdRef.current;

    setLoading(true);

    try {
      const response = await electionsApi.getRounds(electionUuid);
      const data = response.data?.data ?? [];

      if (requestId !== requestIdRef.current) return;

      setRounds(data);

      setQuotaValues(
        Object.fromEntries(
          data
            .filter((round) => round.candidates_to_advance != null)
            .map((round) => [
              round.uuid,
              String(round.candidates_to_advance),
            ])
        )
      );
    } catch {
      if (requestId === requestIdRef.current) {
        toast.error('Impossible de charger les tours.');
      }
    } finally {
      if (requestId === requestIdRef.current) {
        setLoading(false);
      }
    }
  }, [electionUuid]);

  useEffect(() => {
    load();

    return () => {
      requestIdRef.current += 1;
    };
  }, [load]);

  /**
   * Enregistre le nombre de candidats à qualifier pour un tour.
   */
  const updateQuota = async (round) => {
    const rawValue = quotaValues[round.uuid];
    const value = Number(rawValue);

    if (
      rawValue === undefined ||
      rawValue.trim() === '' ||
      !Number.isInteger(value) ||
      value < 1
    ) {
      toast.error('Le nombre de candidats doit être un entier supérieur à zéro.');

      setQuotaValues((previous) => ({
        ...previous,
        [round.uuid]: String(round.candidates_to_advance ?? ''),
      }));

      return;
    }

    if (value === Number(round.candidates_to_advance)) return;

    setBusyRoundUuid(round.uuid);

    try {
      await electionsApi.updateRound(electionUuid, round.uuid, {
        candidates_to_advance: value,
      });

      await load();

      toast.success('Nombre de qualifiés enregistré.');
    } catch (error) {
      toast.error(
        error.response?.data?.message ?? 'Modification impossible.'
      );
    } finally {
      setBusyRoundUuid(null);
    }
  };

  /**
   * Démarre un tour programmé.
   */
  const start = async (round) => {
    setBusyRoundUuid(round.uuid);

    try {
      await electionsApi.startRound(electionUuid, round.uuid);

      await load();

      toast.success(`Tour ${round.round_number} démarré.`);
    } catch (error) {
      toast.error(
        error.response?.data?.message ?? 'Démarrage impossible.'
      );
    } finally {
      setBusyRoundUuid(null);
    }
  };

  /**
   * Ouvre la modale de sélection du candidat pour départager une égalité.
   */
  const openTieModal = (round) => {
    const candidates = round.pending_tie_candidates ?? [];

    if (!candidates.length) {
      toast.error('Aucun candidat disponible pour ce départage.');
      return;
    }

    setTieRound(round);
    setTieCandidateUuid('');
  };

  /**
   * Enregistre le candidat retenu pour départager une égalité.
   */
  const resolveTie = async () => {
    if (!tieRound || !tieCandidateUuid) {
      toast.error('Sélectionne un candidat.');
      return;
    }

    setBusyRoundUuid(tieRound.uuid);

    try {
      await electionsApi.resolveRoundTie(
        electionUuid,
        tieRound.uuid,
        [tieCandidateUuid]
      );

      setTieRound(null);
      setTieCandidateUuid('');

      await load();

      toast.success('Égalité départagée.');
    } catch (error) {
      toast.error(
        error.response?.data?.message ?? 'Choix refusé.'
      );
    } finally {
      setBusyRoundUuid(null);
    }
  };

  if (!electionUuid) return null;

  return (
    <>
      <section className="h-full bg-white border border-[var(--color-gray-light)] rounded-lg shadow-sm overflow-hidden">
        {/* En-tête */}
        <div className="px-5 py-4 border-b border-[var(--color-gray-light)]">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-[var(--color-primary-light)] text-[var(--color-primary)] flex items-center justify-center">
              <Layers3 size={21} />
            </div>

            <div>
              <h2 className="text-lg font-semibold text-dark">
                Gestion des tours
              </h2>

              <p className="text-xs text-gray mt-0.5">
                Suivi et configuration des tours de scrutin
              </p>
            </div>
          </div>
        </div>

        {/* Contenu */}
        <div className="p-4 sm:p-5">
          {loading && rounds.length === 0 ? (
            <div className="flex items-center justify-center py-10 gap-3 text-gray">
              <LoaderCircle size={20} className="animate-spin" />
              <span className="text-sm">Chargement des tours...</span>
            </div>
          ) : rounds.length === 0 ? (
            <div className="py-8 text-center">
              <Layers3
                size={30}
                className="mx-auto mb-3 text-[var(--color-gray-light)]"
              />

              <p className="font-medium text-gray-dark">
                Aucun tour configuré
              </p>

              <p className="text-sm text-gray mt-1">
                Aucun tour n'est disponible pour cette élection.
              </p>
            </div>
          ) : (
            <div className="space-y-3">
              {rounds.map((round) => {
                const status = STATUS_CONFIG[round.status] ?? {
                  label: String(round.status ?? 'Inconnu')
                    .replaceAll('_', ' '),
                  className: 'bg-gray-100 text-gray-700 ring-gray-200',
                  icon: Clock3,
                };

                const StatusIcon = status.icon;
                const isBusy = busyRoundUuid === round.uuid;

                return (
                  <article
                    key={round.uuid}
                    className="border border-[var(--color-gray-light)] rounded-lg p-4 hover:border-[var(--color-primary)]/40 transition-colors"
                  >
                    <div className="flex flex-col gap-3">
                      {/* Titre et statut */}
                      <div className="flex items-center justify-between gap-3">
                        <h3 className="font-semibold text-dark">
                          Tour {round.round_number}
                        </h3>

                        <span
                          className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium ring-1 ring-inset ${status.className}`}
                        >
                          <StatusIcon size={13} />
                          {status.label}
                        </span>
                      </div>

                      {/* Informations */}
                      <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div className="flex items-center gap-2 text-sm text-gray">
                          <CalendarDays
                            size={16}
                            className="shrink-0"
                          />

                          <span>{formatDate(round.starts_at)}</span>
                        </div>

                        {round.candidates_to_advance != null && (
                          <label className="flex items-center gap-2 text-sm text-gray-dark">
                            <Users size={16} className="shrink-0" />

                            <span className="whitespace-nowrap">
                              À qualifier
                            </span>

                            <input
                              type="number"
                              min="1"
                              step="1"
                              value={
                                quotaValues[round.uuid] ??
                                String(round.candidates_to_advance)
                              }
                              disabled={busyRoundUuid !== null}
                              onChange={(event) =>
                                setQuotaValues((previous) => ({
                                  ...previous,
                                  [round.uuid]: event.target.value,
                                }))
                              }
                              onBlur={() => updateQuota(round)}
                              onKeyDown={(event) => {
                                if (event.key === 'Enter') {
                                  event.currentTarget.blur();
                                }
                              }}
                              aria-label={`Nombre de candidats à qualifier pour le tour ${round.round_number}`}
                              className="w-20 border border-[var(--color-gray-light)] rounded-md px-2 py-1.5 text-sm text-dark focus:outline-none focus:ring-2 focus:ring-[var(--color-primary)]/20 focus:border-[var(--color-primary)] disabled:opacity-50"
                            />
                          </label>
                        )}
                      </div>

                      {/* Actions */}
                      {(round.status === 'scheduled' ||
                        round.status === 'waiting_tiebreak') && (
                        <div className="flex flex-wrap justify-end gap-2 pt-2 border-t border-[var(--color-gray-light)]">
                          {round.status === 'scheduled' && (
                            <button
                              type="button"
                              disabled={busyRoundUuid !== null}
                              onClick={() => start(round)}
                              className="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-md bg-[var(--color-primary)] text-white text-sm font-medium hover:bg-[var(--color-primary-hover)] disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                            >
                              {isBusy ? (
                                <LoaderCircle size={16} className="animate-spin" />
                              ) : (
                                <Clock3 size={16} />
                              )}

                              Démarrer le tour
                            </button>
                          )}

                          {round.status === 'waiting_tiebreak' && (
                            <button
                              type="button"
                              disabled={
                                busyRoundUuid !== null ||
                                !(round.pending_tie_candidates ?? []).length
                              }
                              onClick={() => openTieModal(round)}
                              className="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-md bg-[var(--color-primary)] text-white text-sm font-medium hover:bg-[var(--color-primary-hover)] disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                            >
                              <Users size={16} />
                              Départager l'égalité
                            </button>
                          )}
                        </div>
                      )}
                    </div>
                  </article>
                );
              })}
            </div>
          )}
        </div>
      </section>

      {/* Modale de départage */}
      {tieRound && (
        <div
          className="fixed inset-0 z-100 bg-black/50 flex items-center justify-center p-4"
          onMouseDown={(event) => {
            if (event.target === event.currentTarget && !busyRoundUuid) {
              setTieRound(null);
            }
          }}
        >
          <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="tie-modal-title"
            className="w-full max-w-md bg-white rounded-lg shadow-xl p-6"
          >
            <div className="flex items-center justify-between gap-3 mb-2">
              <h3
                id="tie-modal-title"
                className="text-lg font-semibold text-dark"
              >
                Départager l'égalité
              </h3>

              <button
                type="button"
                onClick={() => setTieRound(null)}
                disabled={busyRoundUuid !== null}
                aria-label="Fermer"
                className="p-2 rounded-md text-gray hover:bg-gray-100 disabled:opacity-50"
              >
                <X size={19} />
              </button>
            </div>

            <p className="text-sm text-gray mb-5">
              Sélectionne le candidat retenu pour le tour{' '}
              {tieRound.round_number}.
            </p>

            <label
              htmlFor="tie-candidate"
              className="block text-sm font-medium text-gray-dark mb-2"
            >
              Candidat retenu
            </label>

            <select
              id="tie-candidate"
              value={tieCandidateUuid}
              onChange={(event) =>
                setTieCandidateUuid(event.target.value)
              }
              className="w-full border border-[var(--color-gray-light)] rounded-md px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-[var(--color-primary)]/20 focus:border-[var(--color-primary)]"
            >
              <option value="">Sélectionner un candidat</option>

              {(tieRound.pending_tie_candidates ?? []).map((candidate) => (
                <option key={candidate.uuid} value={candidate.uuid}>
                  {candidate.full_name}
                </option>
              ))}
            </select>

            <div className="flex justify-end gap-3 mt-6">
              <button
                type="button"
                disabled={busyRoundUuid !== null}
                onClick={() => setTieRound(null)}
                className="px-4 py-2 rounded-md border border-[var(--color-gray-light)] text-gray-dark text-sm hover:bg-gray-50 disabled:opacity-50"
              >
                Annuler
              </button>

              <button
                type="button"
                disabled={!tieCandidateUuid || busyRoundUuid !== null}
                onClick={resolveTie}
                className="inline-flex items-center gap-2 px-4 py-2 rounded-md bg-[var(--color-primary)] text-white text-sm font-medium hover:bg-[var(--color-primary-hover)] disabled:opacity-50 disabled:cursor-not-allowed"
              >
                {busyRoundUuid ? (
                  <LoaderCircle size={16} className="animate-spin" />
                ) : null}

                Confirmer le choix
              </button>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
