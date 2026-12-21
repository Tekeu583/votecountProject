import React, { useState, useEffect, useCallback, useRef } from 'react';
import { useSearchParams } from 'react-router-dom';
import {
  Download,
  FileText,
  FileSpreadsheet,
  File,
  ChevronLeft,
  ChevronRight,
  RefreshCw,
  Info,
} from 'lucide-react';
import {
  PieChart,
  Pie,
  Cell,
  Tooltip,
  Legend,
  ResponsiveContainer,
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
} from 'recharts';
import jsPDF from 'jspdf';
import autoTable from 'jspdf-autotable';
import * as XLSX from 'xlsx';
import { saveAs } from 'file-saver';
import toast from 'react-hot-toast';
import { FadeLoader } from 'react-spinners';
import { useOrg } from '@hooks/useOrg';
import { electionsApi, resultsApi } from '@services/api';
import ElectionRoundsPanel from '@components/dashboard/ElectionRoundsPanel';

const COLORS = [
  '#0A4174',
  '#3B82F6',
  '#64748B',
  '#22C55E',
  '#F59E0B',
  '#EF4444',
];

const TOP_LIMIT = 5;
const PAGE_SIZE = 20;

/**
 * Regroupe les candidats au-delà de TOP_LIMIT dans une tranche « Autres ».
 */
const buildPieData = (rows) => {
  const sorted = [...rows].sort((a, b) => b.voix - a.voix);
  const top = sorted.slice(0, TOP_LIMIT);
  const rest = sorted.slice(TOP_LIMIT);
  const restTotal = rest.reduce((sum, row) => sum + row.voix, 0);

  const pie = top.map((row, index) => ({
    name: row.candidat,
    value: row.voix,
    color: COLORS[index % COLORS.length],
  }));

  if (restTotal > 0) {
    pie.push({
      name: `Autres (${rest.length})`,
      value: restTotal,
      color: COLORS[COLORS.length - 1],
    });
  }

  return pie;
};

/**
 * Affiche les résultats d'une élection et les outils de suivi de ses tours.
 */
const Resultats = () => {
  const { org } = useOrg();
  const [searchParams, setSearchParams] = useSearchParams();

  const [elections, setElections] = useState([]);
  const [loadingElections, setLoadingElections] = useState(true);
  const [selectedElectionUuid, setSelectedElectionUuid] = useState('');
  const [showExportMenu, setShowExportMenu] = useState(false);
  const [page, setPage] = useState(1);

  const [loadingResults, setLoadingResults] = useState(false);
  const [notReady, setNotReady] = useState(false);
  const [electionDetail, setElectionDetail] = useState(null);
  const [rows, setRows] = useState([]);
  const [recalculating, setRecalculating] = useState(false);

  const recalculationTimerRef = useRef(null);

  /**
   * Charge les élections de l'organisation et restaure la sélection URL.
   */
  useEffect(() => {
    if (!org?.uuid) return undefined;

    let cancelled = false;

    const fetchElections = async () => {
      setLoadingElections(true);

      try {
        const response = await electionsApi.getAll({
          organization_uuid: org.uuid,
          per_page: 100,
        });

        if (cancelled) return;

        const list = response.data?.data ?? [];
        setElections(list);

        const fromQuery = searchParams.get('election');
        const initial =
          list.find((election) => election.uuid === fromQuery)?.uuid ??
          list[0]?.uuid ??
          '';

        setSelectedElectionUuid(initial);

        if (initial !== fromQuery) {
          setSearchParams(initial ? { election: initial } : {});
        }
      } catch {
        if (!cancelled) {
          toast.error('Impossible de charger les élections.');
        }
      } finally {
        if (!cancelled) {
          setLoadingElections(false);
        }
      }
    };

    fetchElections();

    return () => {
      cancelled = true;
    };
  }, [org?.uuid, searchParams, setSearchParams]);

  /**
   * Nettoie le délai de réactualisation si la page est démontée.
   */
  useEffect(() => {
    return () => {
      if (recalculationTimerRef.current) {
        window.clearTimeout(recalculationTimerRef.current);
      }
    };
  }, []);

  /**
   * Change l'élection sélectionnée et réinitialise les données affichées.
   */
  const handleSelectElection = (uuid) => {
    if (recalculationTimerRef.current) {
      window.clearTimeout(recalculationTimerRef.current);
      recalculationTimerRef.current = null;
    }

    setRecalculating(false);
    setSelectedElectionUuid(uuid);
    setElectionDetail(null);
    setRows([]);
    setNotReady(false);
    setPage(1);
    setShowExportMenu(false);
    setSearchParams(uuid ? { election: uuid } : {});
  };

  /**
   * Charge les détails de l'élection et ses résultats définitifs.
   */
  const loadResults = useCallback(async () => {
    if (!selectedElectionUuid) {
      setElectionDetail(null);
      setRows([]);
      setNotReady(false);
      setLoadingResults(false);
      return;
    }

    setLoadingResults(true);
    setNotReady(false);
    setRows([]);

    try {
      const detailResponse = await electionsApi.get(selectedElectionUuid);
      const election = detailResponse.data?.data;

      setElectionDetail(election);

      const isClosed = ['closed', 'completed'].includes(election?.status);

      if (!isClosed) {
        setNotReady(true);
        return;
      }

      const finalResponse = await resultsApi.final(selectedElectionUuid);
      const results = finalResponse.data?.data?.results ?? [];

      const candidatesByUuid = Object.fromEntries(
        (election.candidates ?? []).map((candidate) => [
          candidate.uuid,
          candidate,
        ])
      );

      setRows(
        results.map((result) => ({
          rang: result.rank,
          categorie: result.category_name ?? '',
          candidat:
            candidatesByUuid[result.candidate_uuid]?.full_name ?? '—',
          voix: result.total_votes ?? 0,
          pourcentage:
            Math.round((result.percentage ?? 0) * 10) / 10,
        }))
      );

      setPage(1);
    } catch (error) {
      if (error.response?.status === 404) {
        setNotReady(true);
      } else {
        toast.error('Erreur de chargement des résultats.');
      }
    } finally {
      setLoadingResults(false);
    }
  }, [selectedElectionUuid]);

  useEffect(() => {
    loadResults();
  }, [loadResults]);

  /**
   * Lance le recalcul des résultats puis actualise les données.
   */
  const handleRecalculate = async () => {
    if (!selectedElectionUuid || recalculating) return;

    setRecalculating(true);

    try {
      await resultsApi.calculate(selectedElectionUuid);

      toast.success(
        'Calcul des résultats lancé — actualisation dans quelques secondes...'
      );

      if (recalculationTimerRef.current) {
        window.clearTimeout(recalculationTimerRef.current);
      }

      recalculationTimerRef.current = window.setTimeout(async () => {
        try {
          await loadResults();
        } finally {
          setRecalculating(false);
          recalculationTimerRef.current = null;
        }
      }, 4000);
    } catch (error) {
      toast.error(
        error.response?.data?.message ??
        'Erreur lors du lancement du calcul.'
      );
      setRecalculating(false);
    }
  };

  /**
   * Exporte les résultats dans le format demandé.
   */
  const handleExport = (format) => {
    setShowExportMenu(false);

    const filename = `Resultats_${(
      electionDetail?.title ?? 'election'
    ).replace(/\s+/g, '_')}`;

    if (format === 'csv') {
      const escapeCsv = (value) =>
        `"${String(value ?? '').replace(/"/g, '""')}"`;

      const csvContent = [
        ['Catégorie', 'Rang', 'Candidat', 'Voix', 'Pourcentage'].join(','),
        ...rows.map((row) =>
          [
            escapeCsv(row.categorie),
            row.rang,
            escapeCsv(row.candidat),
            row.voix,
            `${row.pourcentage}%`,
          ].join(',')
        ),
      ].join('\n');

      const blob = new Blob(['\uFEFF', csvContent], {
        type: 'text/csv;charset=utf-8;',
      });

      saveAs(blob, `${filename}.csv`);
    } else if (format === 'excel') {
      const worksheet = XLSX.utils.json_to_sheet(
        rows.map((row) => ({
          Rang: row.rang,
          Catégorie: row.categorie,
          Candidat: row.candidat,
          Voix: row.voix,
          Pourcentage: `${row.pourcentage}%`,
        }))
      );

      const workbook = XLSX.utils.book_new();
      XLSX.utils.book_append_sheet(workbook, worksheet, 'Résultats');
      XLSX.writeFile(workbook, `${filename}.xlsx`);
    } else if (format === 'pdf') {
      const doc = new jsPDF();

      doc.setFontSize(16);
      doc.text(
        `Résultats du scrutin : ${electionDetail?.title ?? ''}`,
        14,
        20
      );

      autoTable(doc, {
        startY: 30,
        head: [['Catégorie', 'Rang', 'Candidat', 'Voix', 'Pourcentage']],
        body: rows.map((row) => [
          row.categorie,
          row.rang,
          row.candidat,
          row.voix,
          `${row.pourcentage}%`,
        ]),
        theme: 'grid',
      });

      doc.save(`${filename}.pdf`);
    }
  };

  const pieData = buildPieData(rows);
  const totalVotes = rows.reduce((sum, row) => sum + row.voix, 0);
  const totalPages = Math.max(1, Math.ceil(rows.length / PAGE_SIZE));
  const paginatedRows = rows.slice(
    (page - 1) * PAGE_SIZE,
    page * PAGE_SIZE
  );

  // Une élection publique ne possède pas nécessairement de liste fixe d'électeurs.
  const showParticipation =
    electionDetail?.election_mode !== 'public';

  if (loadingElections) {
    return (
      <div className="h-[calc(100vh-68px)] flex items-center justify-center">
        <FadeLoader
          color="#0A4174"
          cssOverride={{ display: 'block', margin: '0 auto' }}
        />
      </div>
    );
  }

  return (
    <div className="flex-1 min-w-0 bg-background-white p-3 md:p-5 overflow-auto">
      {/* En-tête */}
      <div className="mb-7">
        <div className="flex flex-col xl:flex-row xl:items-start justify-between gap-5">
          <div className="flex flex-col gap-3 min-w-0">
            <div className="flex flex-col sm:flex-row sm:items-center gap-3">
              <h1 className="text-2xl md:text-3xl font-semibold text-dark">
                Résultats du scrutin
              </h1>

              <select
                value={selectedElectionUuid}
                onChange={(event) =>
                  handleSelectElection(event.target.value)
                }
                disabled={elections.length === 0}
                aria-label="Sélectionner une élection"
                className="bg-white border border-gray-light rounded-md px-4 py-2.5 text-sm font-medium focus:outline-none focus:border-[var(--color-primary)] w-full sm:w-auto sm:min-w-[260px] disabled:opacity-60"
              >
                {elections.map((election) => (
                  <option key={election.uuid} value={election.uuid}>
                    {election.title}
                  </option>
                ))}
              </select>
            </div>

            {electionDetail && (
              <span
                className={`px-3 py-1 text-xs font-semibold rounded-full w-fit ${['closed', 'completed'].includes(electionDetail.status)
                    ? 'bg-green-100 text-green-700'
                    : 'bg-amber-100 text-amber-700'
                  }`}
              >
                {electionDetail.status_label}
              </span>
            )}
          </div>

          <div className="flex flex-col sm:flex-row gap-3 shrink-0">
            {electionDetail?.status === 'closed' && (
              <button
                type="button"
                onClick={handleRecalculate}
                disabled={recalculating || loadingResults}
                className="btn-secondary flex items-center justify-center gap-2 font-medium px-5 py-3 disabled:opacity-50 disabled:cursor-not-allowed"
              >
                <RefreshCw
                  size={18}
                  className={recalculating ? 'animate-spin' : ''}
                />
                {recalculating
                  ? 'Calcul en cours...'
                  : 'Recalculer les résultats'}
              </button>
            )}

            <div className="relative">
              <button
                type="button"
                onClick={() => setShowExportMenu((visible) => !visible)}
                disabled={rows.length === 0}
                className="btn-primary flex items-center justify-center gap-2 font-medium px-5 py-3 disabled:opacity-50 disabled:cursor-not-allowed"
              >
                <Download size={18} />
                Exporter le rapport
              </button>

              {showExportMenu && (
                <>
                  <button
                    type="button"
                    aria-label="Fermer le menu d'export"
                    className="fixed inset-0 z-40 cursor-default"
                    onClick={() => setShowExportMenu(false)}
                  />

                  <div className="absolute right-0 mt-2 w-56 bg-white rounded-lg shadow-lg border border-gray-light py-2 z-50">
                    <button
                      type="button"
                      onClick={() => handleExport('csv')}
                      className="w-full px-4 py-3 hover:bg-background-white flex items-center gap-3 text-sm text-gray-dark"
                    >
                      <FileText size={18} />
                      Exporter en CSV
                    </button>

                    <button
                      type="button"
                      onClick={() => handleExport('excel')}
                      className="w-full px-4 py-3 hover:bg-background-white flex items-center gap-3 text-sm text-gray-dark"
                    >
                      <FileSpreadsheet
                        size={18}
                        className="text-emerald-600"
                      />
                      Exporter en Excel
                    </button>

                    <button
                      type="button"
                      onClick={() => handleExport('pdf')}
                      className="w-full px-4 py-3 hover:bg-background-white flex items-center gap-3 text-sm text-gray-dark"
                    >
                      <File size={18} className="text-red-600" />
                      Exporter en PDF
                    </button>
                  </div>
                </>
              )}
            </div>
          </div>
        </div>
      </div>

      {loadingResults ? (
        <div className="py-20 flex justify-center">
          <FadeLoader color="#0A4174" />
        </div>
      ) : elections.length === 0 ? (
        <div className="bg-white rounded-lg p-10 text-center text-gray border border-gray-light">
          Aucune élection dans cette organisation.
        </div>
      ) : notReady ? (
        <>
          {/* Les tours restent accessibles avant la publication des résultats. */}
          <div className="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-8 items-stretch">
            <div className="min-w-0">
              <ElectionRoundsPanel
                electionUuid={selectedElectionUuid}
              />
            </div>

            <div className="bg-white border border-gray-light rounded-lg p-7 sm:p-9 flex flex-col items-center justify-center text-center min-h-[280px]">
              <div className="w-14 h-14 rounded-full bg-[var(--color-primary-light)] text-[var(--color-primary)] flex items-center justify-center mb-4">
                <Info size={28} />
              </div>

              <h2 className="font-semibold text-lg text-dark">
                Résultats indisponibles
              </h2>

              <p className="text-sm text-gray max-w-md mt-2 leading-relaxed">
                Les résultats définitifs seront disponibles à la clôture
                de cette élection. Vous pouvez néanmoins suivre les
                différents tours du scrutin.
              </p>
            </div>
          </div>
        </>
      ) : (
        <>
          {/* Statistiques */}
          <div
            className={`grid grid-cols-1 md:grid-cols-2 gap-5 mb-8 ${showParticipation ? 'xl:grid-cols-4' : 'xl:grid-cols-3'
              }`}
          >
            {[
              {
                label: 'Total inscrits',
                value:
                  electionDetail?.statistics?.total_electors ?? '—',
              },
              {
                label: 'Suffrages exprimés',
                value: totalVotes,
              },
              {
                label: 'Candidats',
                value:
                  electionDetail?.candidates_count ??
                  electionDetail?.candidates?.length ??
                  rows.length,
              },
              showParticipation && {
                label: 'Taux de participation',
                value:
                  electionDetail?.statistics?.participation_rate != null
                    ? `${Math.round(
                      electionDetail.statistics.participation_rate
                    )}%`
                    : '—',
                highlight: true,
              },
            ]
              .filter(Boolean)
              .map((stat) => (
                <div
                  key={stat.label}
                  className="bg-white rounded-lg p-5 sm:p-6 shadow-sm border border-gray-light"
                >
                  <p className="text-sm text-gray">
                    {stat.label}
                  </p>

                  <p
                    className={`text-3xl sm:text-4xl font-semibold mt-3 ${stat.highlight
                        ? 'text-[var(--color-primary)]'
                        : 'text-dark'
                      }`}
                  >
                    {stat.value}
                  </p>
                </div>
              ))}
          </div>

          {/* Gestion des tours et camembert */}
          <div className="grid grid-cols-1 xl:grid-cols-2 gap-6 mb-8 items-stretch">
            <div className="min-w-0">
              <ElectionRoundsPanel
                electionUuid={selectedElectionUuid}
              />
            </div>

            <div className="bg-white rounded-lg p-5 sm:p-7 shadow-sm border border-gray-light min-w-0">
              <div className="mb-4">
                <h2 className="font-semibold text-dark">
                  Distribution des voix par candidat
                </h2>
                <p className="text-xs text-gray mt-1">
                  Répartition des suffrages exprimés.
                </p>
              </div>

              {pieData.length === 0 ? (
                <div className="h-80 flex items-center justify-center text-sm text-gray">
                  Aucune voix à représenter.
                </div>
              ) : (
                <div className="h-80">
                  <ResponsiveContainer width="100%" height="100%">
                    <PieChart>
                      <Pie
                        data={pieData}
                        cx="50%"
                        cy="45%"
                        innerRadius={75}
                        outerRadius={112}
                        paddingAngle={2}
                        dataKey="value"
                        nameKey="name"
                      >
                        {pieData.map((entry, index) => (
                          <Cell
                            key={`cell-${index}`}
                            fill={entry.color}
                            stroke="#FFFFFF"
                            strokeWidth={2}
                          />
                        ))}
                      </Pie>

                      <Tooltip
                        formatter={(value) => [
                          `${value} voix`,
                          'Suffrages',
                        ]}
                      />

                      <Legend
                        verticalAlign="bottom"
                        iconType="circle"
                        wrapperStyle={{ fontSize: '12px' }}
                      />
                    </PieChart>
                  </ResponsiveContainer>
                </div>
              )}
            </div>
          </div>

          {/* Graphique en barres */}
          <div className="bg-white rounded-lg p-5 sm:p-7 shadow-sm border border-gray-light mb-8">
            <div className="mb-5">
              <h2 className="font-semibold text-dark">
                Voix par candidat
              </h2>
              <p className="text-xs text-gray mt-1">
                Comparaison du nombre de suffrages obtenus.
              </p>
            </div>

            {rows.length === 0 ? (
              <div className="h-72 flex items-center justify-center text-sm text-gray">
                Aucun résultat disponible.
              </div>
            ) : (
              <div className="h-80">
                <ResponsiveContainer width="100%" height="100%">
                  <BarChart
                    data={rows.map((row) => ({
                      name: row.candidat,
                      voix: row.voix,
                    }))}
                    margin={{
                      top: 10,
                      right: 20,
                      left: 0,
                      bottom: 55,
                    }}
                  >
                    <CartesianGrid
                      strokeDasharray="3 3"
                      stroke="#CBD5E1"
                      vertical={false}
                    />

                    <XAxis
                      dataKey="name"
                      angle={-25}
                      textAnchor="end"
                      interval={0}
                      height={75}
                      tick={{ fill: '#64748B', fontSize: 11 }}
                    />

                    <YAxis
                      allowDecimals={false}
                      tick={{ fill: '#64748B', fontSize: 12 }}
                    />

                    <Tooltip
                      formatter={(value) => [
                        `${value} voix`,
                        'Suffrages',
                      ]}
                    />

                    <Bar
                      dataKey="voix"
                      fill="#0A4174"
                      radius={[6, 6, 0, 0]}
                      maxBarSize={55}
                    />
                  </BarChart>
                </ResponsiveContainer>
              </div>
            )}
          </div>

          {/* Décompte final */}
          <div className="bg-white rounded-lg shadow-sm border border-gray-light overflow-hidden">
            <div className="px-5 sm:px-7 py-5 border-b border-gray-light">
              <h2 className="font-semibold text-dark">
                Décompte final des voix
              </h2>

              <p className="text-sm text-gray mt-1">
                Classement détaillé des candidats par nombre de suffrages.
              </p>
            </div>

            {rows.length === 0 ? (
              <div className="p-10 text-center text-sm text-gray">
                Aucun résultat à afficher.
              </div>
            ) : (
              <>
                <div className="overflow-x-auto">
                  <table className="w-full min-w-[800px]">
                    <thead>
                      <tr className="bg-background-white border-b border-gray-light">
                        <th className="text-left py-3 px-4 font-semibold text-xs text-gray">
                          RANG
                        </th>
                        <th className="text-left py-3 px-4 font-semibold text-xs text-gray">
                          CATÉGORIE
                        </th>
                        <th className="text-left py-3 px-4 font-semibold text-xs text-gray">
                          CANDIDAT
                        </th>
                        <th className="text-left py-3 px-4 font-semibold text-xs text-gray">
                          VOIX
                        </th>
                        <th className="text-left py-3 px-4 font-semibold text-xs text-gray">
                          POURCENTAGE
                        </th>
                      </tr>
                    </thead>

                    <tbody className="divide-y divide-gray-light">
                      {paginatedRows.map((item) => (
                        <tr
                          key={`${item.categorie}-${item.rang}-${item.candidat}`}
                          className="hover:bg-[var(--color-primary-light)]/50 transition-colors"
                        >
                          <td className="px-4 py-3">
                            <div
                              className={`flex items-center justify-center w-9 h-9 rounded-full font-semibold text-sm ${item.rang === 1
                                  ? 'bg-amber-100 text-amber-700'
                                  : item.rang === 2
                                    ? 'bg-slate-200 text-slate-700'
                                    : item.rang === 3
                                      ? 'bg-orange-100 text-orange-700'
                                      : 'bg-background-white text-gray-dark'
                                }`}
                            >
                              {item.rang}
                            </div>
                          </td>

                          <td className="px-4 py-3 text-sm text-gray">
                            {item.categorie || '—'}
                          </td>

                          <td className="px-4 py-3 font-medium text-sm text-dark">
                            {item.candidat}
                          </td>

                          <td className="px-4 py-3 font-semibold text-sm text-dark">
                            {item.voix}
                          </td>

                          <td className="px-4 py-3">
                            <div className="flex items-center gap-3 min-w-[180px]">
                              <span className="text-sm font-medium text-gray-dark w-16">
                                {item.pourcentage}%
                              </span>

                              <div className="flex-1 h-2 bg-gray-light/60 rounded-full overflow-hidden">
                                <div
                                  className="h-full bg-[var(--color-primary)] rounded-full transition-all"
                                  style={{
                                    width: `${Math.min(
                                      100,
                                      Math.max(0, item.pourcentage)
                                    )}%`,
                                  }}
                                />
                              </div>
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>

                {/* Pagination */}
                {rows.length > PAGE_SIZE && (
                  <div className="flex flex-col sm:flex-row justify-between items-center px-5 py-4 border-t border-gray-light text-sm gap-3">
                    <span className="text-gray">
                      {(page - 1) * PAGE_SIZE + 1} à{' '}
                      {Math.min(page * PAGE_SIZE, rows.length)} sur{' '}
                      {rows.length}
                    </span>

                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() =>
                          setPage((current) => Math.max(current - 1, 1))
                        }
                        disabled={page === 1}
                        aria-label="Page précédente"
                        className="px-3 py-2 border border-gray-light rounded-md disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50"
                      >
                        <ChevronLeft size={17} />
                      </button>

                      <span className="px-3 py-2 bg-[var(--color-primary)] text-white rounded-md font-medium">
                        {page} / {totalPages}
                      </span>

                      <button
                        type="button"
                        onClick={() =>
                          setPage((current) =>
                            Math.min(current + 1, totalPages)
                          )
                        }
                        disabled={page >= totalPages}
                        aria-label="Page suivante"
                        className="px-3 py-2 border border-gray-light rounded-md disabled:opacity-40 disabled:cursor-not-allowed hover:bg-gray-50"
                      >
                        <ChevronRight size={17} />
                      </button>
                    </div>
                  </div>
                )}
              </>
            )}
          </div>
        </>
      )}
    </div>
  );
};

export default Resultats;