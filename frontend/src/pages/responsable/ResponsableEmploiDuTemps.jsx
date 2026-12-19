import React, { useEffect, useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { EmptyState, ErrorState, Loader } from '../../components/ui/States';
import WeekGrid from '../../components/ui/WeekGrid';
import WeekNav from '../../components/ui/WeekNav';
import NouvelleSeanceModal from './NouvelleSeanceModal';
import NouvelEdtModal from './NouvelEdtModal';
import { useAuth } from '../../context/AuthContext';
import { CRENEAUX, JOURS, formatDate, formatPlage, libelleSemaine, lundiDepuis, startOfWeek, weekRange } from '../../utils/dates';
import { dispoPourCreneau, indispoPourDate } from '../../utils/disponibilites';
import { downloadErrorMessage, downloadResponse } from '../../services/download';
import LienVisio from '../../components/ui/LienVisio';

const nomComplet = (u) => (u ? [u.prenom, u.nom].filter(Boolean).join(' ') : '—');
const nomPromotion = (promotions, id) => (promotions || []).find((p) => Number(p.id) === Number(id))?.nom;

// Couleur de fond d'une case selon la disponibilité de l'enseignant affiché (à cette date précise).
function fondDisponibilite(dispos, jourIdx, cr, date) {
  const indispo = indispoPourDate(dispos, date);
  if (indispo) return { bg: '#FEF2F2', label: `Indispo${indispo.motif ? ` : ${indispo.motif}` : ''}`, statut: 'INDISPONIBLE' };
  const d = dispoPourCreneau(dispos, date, cr);
  if (!d) return { bg: '#fff', label: null, statut: null };
  if (d.modalite === 'EN_LIGNE') return { bg: '#F0F9FF', label: 'Dispo En ligne', statut: 'EN_LIGNE' };
  return { bg: '#F0FDF4', label: 'Dispo Présentiel', statut: d.modalite };
}

export default function ResponsableEmploiDuTemps() {
  const toast = useToast();
  const { user } = useAuth();
  const [creationOpen, setCreationOpen] = useState(false);
  const [suppressionOpen, setSuppressionOpen] = useState(false);
  const [deletedEdtId, setDeletedEdtId] = useState(null);
  const [params, setParams] = useSearchParams();
  const [weekStart, setWeekStart] = useState(startOfWeek());
  const [promotionId, setPromotionId] = useState('');
  const [filtrePromo, setFiltrePromo] = useState(''); // filtre de la liste : ?promotion_id=
  const [ensFiltre, setEnsFiltre] = useState('');
  const [nouvelle, setNouvelle] = useState(null); // { date, creneau }
  const [detail, setDetail] = useState(null);
  const [exportingPdf, setExportingPdf] = useState(false);

  // Données de base : mes emplois du temps (filtrables par promotion), salles, enseignants, promotions de mes filières.
  const base = useApi(async () => {
    const [edts, salles, enseignants, filieres] = await Promise.all([
      api.get('/emplois-du-temps', { params: filtrePromo ? { promotion_id: filtrePromo } : {} }),
      api.get('/salles'),
      api.get('/enseignants'),
      api.get('/filieres'),
    ]);
    const filieresList = asList(filieres.data);
    const miennes = filieresList.filter((f) => Number(f.responsable_id) === Number(user.id));
    const promos = await Promise.all(
      miennes.map((f) => api.get(`/filieres/${f.id}/promotions`).then((r) => asList(r.data)).catch(() => [])),
    );
    return {
      edts: asList(edts.data),
      salles: asList(salles.data),
      enseignants: asList(enseignants.data),
      filieres: filieresList,
      promotions: promos.flat(),
    };
  }, [filtrePromo, user.id]);

  const premierEdtDisponible = base.data?.edts.find((x) => String(x.id) !== String(deletedEdtId));
  const edtId = params.get('edt') || (premierEdtDisponible ? String(premierEdtDisponible.id) : '');

  useEffect(() => {
    if (deletedEdtId && base.data?.edts && !base.data.edts.some((x) => String(x.id) === String(deletedEdtId))) {
      setDeletedEdtId(null);
    }
  }, [base.data, deletedEdtId]);

  const edt = useApi(() => (edtId ? api.get(`/emplois-du-temps/${edtId}`).then((r) => r.data) : Promise.resolve(null)), [edtId]);

  const promotions = useApi(
    () => (edt.data ? api.get(`/filieres/${edt.data.filiere_id}/promotions`).then((r) => asList(r.data)) : Promise.resolve([])),
    [edt.data?.filiere_id],
  );

  // Un emploi du temps concerne UNE promotion : on la verrouille. Sans promotion (anciens EDT), choix libre.
  useEffect(() => {
    if (edt.data?.promotion_id) {
      const cible = String(edt.data.promotion_id);
      if (promotionId !== cible) setPromotionId(cible);
      return;
    }
    const list = promotions.data || [];
    if (list.length && !list.some((p) => String(p.id) === promotionId)) setPromotionId(String(list[0].id));
  }, [promotions.data, promotionId, edt.data?.promotion_id]);

  // Au chargement d'un EDT : sa semaine (EDT hebdomadaire), sinon la semaine de sa prochaine séance.
  useEffect(() => {
    if (edt.data?.semaine_debut) {
      setWeekStart(lundiDepuis(edt.data.semaine_debut));
      return;
    }
    const seances = edt.data?.seances || [];
    if (!seances.length) return;
    const now = Date.now();
    const prochaine = [...seances].sort((a, b) => new Date(a.debut) - new Date(b.debut)).find((s) => new Date(s.debut).getTime() >= now) || seances[0];
    setWeekStart(startOfWeek(new Date(prochaine.debut)));
  }, [edt.data?.id]);

  // Modules au programme de la promotion de l'EDT (+ modules sans promotion, visibles partout).
  const modules = useApi(
    () =>
      edt.data && promotionId
        ? api.get(`/filieres/${edt.data.filiere_id}/modules`, { params: { promotion_id: promotionId } }).then((r) => asList(r.data))
        : Promise.resolve([]),
    [edt.data?.filiere_id, promotionId, edt.data?.seances?.length],
  );

  const groupes = useApi(
    () => (promotionId ? api.get(`/promotions/${promotionId}/groupes`).then((r) => asList(r.data)) : Promise.resolve([])),
    [promotionId],
  );

  useEffect(() => {
    if (!ensFiltre && base.data?.enseignants.length) setEnsFiltre(String(base.data.enseignants[0].id));
  }, [base.data, ensFiltre]);

  const dispos = useApi(
    () => (ensFiltre ? api.get(`/enseignants/${ensFiltre}/disponibilites`).then((r) => asList(r.data)) : Promise.resolve([])),
    [ensFiltre],
  );

  const index = useMemo(() => {
    const byId = (list) => Object.fromEntries((list || []).map((x) => [Number(x.id), x]));
    return {
      modules: byId(modules.data),
      salles: byId(base.data?.salles),
      enseignants: byId(base.data?.enseignants),
      groupes: byId(groupes.data),
    };
  }, [modules.data, base.data, groupes.data]);

  const mesFilieres = (base.data?.filieres || []).filter((f) => Number(f.responsable_id) === Number(user.id));
  const creationModal = (
    <NouvelEdtModal
      open={creationOpen}
      filieres={mesFilieres}
      semestreParDefaut={edt.data?.semestre || ''}
      onClose={() => setCreationOpen(false)}
      onCreated={(nouvel) => {
        setCreationOpen(false);
        base.reload();
        if (nouvel?.id) setParams({ edt: String(nouvel.id) });
      }}
    />
  );

  if (base.loading) return <Loader />;
  if (base.error) return <ErrorState error={base.error} onRetry={base.reload} />;
  if (!base.data.edts.length) {
    return (
      <>
        <EmptyState
          title={filtrePromo ? 'Aucun emploi du temps pour cette promotion' : 'Aucun emploi du temps'}
          message={filtrePromo ? 'Retirez le filtre ou créez un emploi du temps pour cette promotion.' : 'Créez un premier emploi du temps (brouillon) pour commencer à planifier.'}
          action={(
            <div className="row">
              {filtrePromo && <button type="button" className="btn btn-outline" onClick={() => setFiltrePromo('')}>Retirer le filtre</button>}
              <button type="button" className="btn btn-primary" onClick={() => setCreationOpen(true)}>+ Nouvel emploi du temps</button>
            </div>
          )}
        />
        {creationModal}
      </>
    );
  }

  const e = edt.data;
  const publie = e?.statut === 'PUBLIE';
  const filiere = base.data.filieres.find((f) => Number(f.id) === Number(e?.filiere_id));
  const promotion = (promotions.data || []).find((p) => String(p.id) === promotionId);
  const seances = (e?.seances || []).filter((s) => String(s.promotion_id) === promotionId);
  const disposList = dispos.data || [];
  const nbEnAttente = (e?.seances || []).filter((s) => s.statut === 'EN_ATTENTE').length;

  async function publier() {
    try {
      await api.post(`/emplois-du-temps/${e.id}/publier`);
      toast('Publié avec succès', `${filiere?.nom || 'Emploi du temps'} publié. Les étudiants et enseignants sont notifiés.`, 'success');
      edt.reload();
      base.reload();
    } catch (err) {
      toast('Publication impossible', apiErrorMessage(err), 'error');
    }
  }

  async function supprimerBrouillon() {
    try {
      await api.delete(`/emplois-du-temps/${e.id}`);
      const prochain = base.data.edts.find((x) => String(x.id) !== String(e.id));
      setDeletedEdtId(String(e.id));
      setSuppressionOpen(false);
      setParams(prochain ? { edt: String(prochain.id) } : {});
      base.reload();
      toast('Brouillon supprimé', 'L’emploi du temps et ses séances ont été supprimés.', 'success');
    } catch (err) {
      toast('Suppression impossible', apiErrorMessage(err), 'error');
    }
  }

  async function telechargerPdf() {
    setExportingPdf(true);
    try {
      const response = await api.get('/exports/emplois-du-temps/pdf', {
        params: {
          ...weekRange(weekStart),
          edt_id: e.id,
          promotion_id: Number(promotionId),
        },
        responseType: 'blob',
      });
      downloadResponse(response, 'KRONOS_Emploi_du_temps.pdf');
      toast('Téléchargement prêt', 'L’emploi du temps a été exporté en PDF.', 'success');
    } catch (err) {
      toast('Export PDF impossible', await downloadErrorMessage(err, 'Le téléchargement a échoué.'), 'error');
    } finally {
      setExportingPdf(false);
    }
  }

  async function actionSeance(s, action) {
    try {
      await api.post(`/seances/${s.id}/${action}`);
      toast(action === 'en-ligne' ? 'Séance passée en ligne' : 'Séance annulée', action === 'en-ligne' ? 'La salle a été libérée.' : 'Le volume horaire a été libéré.', 'primary');
      setDetail(null);
      edt.reload();
    } catch (err) {
      toast('Action impossible', apiErrorMessage(err), 'error');
    }
  }

  const libelleSeance = (s) => {
    const mod = index.modules[Number(s.module_id)];
    const cible = s.groupe_ids?.length ? s.groupe_ids.map((id) => index.groupes[Number(id)]?.nom || `Groupe ${id}`).join(', ') : `Promo complète${promotion ? ` (${promotion.effectif} ét.)` : ''}`;
    const salle = index.salles[Number(s.salle_id)];
    const typeSalle = salle?.type === 'LABO' ? 'Laboratoire' : salle?.type === 'AMPHI' ? 'Amphithéâtre' : 'Salle';
    const lieu = s.en_ligne ? 'En ligne (sans salle)' : salle ? `${typeSalle} ${salle.numero}` : 'Salle —';
    return { mod, cible, lieu, ens: index.enseignants[Number(s.enseignant_id)] };
  };

  return (
    <>
      <div className="card row-between">
        <div>
          <div className="row">
            <h1 style={{ fontSize: 19 }}>Constructeur d’emploi du temps — {filiere?.nom || '…'}</h1>
            {e && <span className={`badge ${publie ? 'badge-success' : 'badge-warning'}`}>{e.statut} • v{e.version}</span>}
            {e && (e.promotion?.nom || promotion?.nom) && <span className="badge badge-primary">{e.promotion?.nom || promotion?.nom}</span>}
          </div>
          <p style={{ fontSize: 12, color: 'var(--muted)', marginTop: 3 }}>
            Fond de grille : <span style={{ color: '#166534', fontWeight: 600 }}>Vert = Dispo Présentiel</span> •{' '}
            <span style={{ color: '#0B7DB0', fontWeight: 600 }}>Bleu clair = Dispo En ligne (sans salle)</span> •{' '}
            <span style={{ color: '#9E5240', fontWeight: 600 }}>Terracotta = Indispo</span>.
          </p>
        </div>
        <div className="row">
          <select
            className="select select-auto"
            value={filtrePromo}
            onChange={(ev) => { setFiltrePromo(ev.target.value); setParams({}); }}
            title="Filtrer la liste par promotion"
          >
            <option value="">Toutes les promotions</option>
            {base.data.promotions.map((p) => <option key={p.id} value={p.id}>{p.nom}</option>)}
          </select>
          <select className="select select-auto" value={edtId} onChange={(ev) => setParams({ edt: ev.target.value })}>
            {base.data.edts.map((x) => {
              const f = base.data.filieres.find((fi) => Number(fi.id) === Number(x.filiere_id));
              const quand = x.semaine_debut ? `Sem. du ${formatDate(lundiDepuis(x.semaine_debut))}` : x.semestre;
              const promo = nomPromotion(base.data.promotions, x.promotion_id);
              return <option key={x.id} value={x.id}>{f?.code || f?.nom || 'Filière'}{promo ? ` • ${promo}` : ''} — {quand} ({x.statut})</option>;
            })}
          </select>
          {e?.promotion_id ? (
            <span className="badge badge-neutral">
              {promotion?.nom || e.promotion?.nom}{promotion ? ` (${promotion.effectif} ét.)` : ''}
            </span>
          ) : (
            <select className="select select-auto" value={promotionId} onChange={(ev) => setPromotionId(ev.target.value)}>
              {(promotions.data || []).map((p) => <option key={p.id} value={p.id}>{p.nom} ({p.effectif} ét.)</option>)}
            </select>
          )}
          <button type="button" className="btn btn-outline" onClick={() => setCreationOpen(true)}>+ Nouvel emploi du temps</button>
          <button
            type="button"
            className="btn btn-outline"
            onClick={telechargerPdf}
            disabled={exportingPdf || !e || !promotionId}
          >
            {exportingPdf ? 'Génération…' : 'Télécharger PDF'}
          </button>
          {e && <Link to={`/responsable/reconduire?edt=${e.id}`} className="btn btn-soft">Reconduire</Link>}
          {e?.statut === 'BROUILLON' && (
            <button type="button" className="btn btn-danger-soft" onClick={() => setSuppressionOpen(true)}>
              Supprimer le brouillon
            </button>
          )}
          <button type="button" className="btn btn-success" disabled={!e || publie} onClick={publier}>
            {publie ? 'Publié' : `Publier (v${e?.version ?? 1})`}
          </button>
        </div>
      </div>

      <div className="grid-2">
        <div className="card row-between" style={{ padding: 14 }}>
          <span style={{ fontSize: 12, fontWeight: 600 }}>Disponibilités affichées :</span>
          <select className="select" style={{ maxWidth: 240 }} value={ensFiltre} onChange={(ev) => setEnsFiltre(ev.target.value)}>
            {base.data.enseignants.map((u) => <option key={u.id} value={u.id}>{nomComplet(u)}</option>)}
          </select>
        </div>
        <div className="card row-between" style={{ padding: 14 }}>
          {e?.semaine_debut ? (
            <div>
              <span className="badge badge-primary">Emploi du temps hebdomadaire</span>
              <p style={{ fontSize: 13, fontWeight: 600, marginTop: 4 }}>{libelleSemaine(lundiDepuis(e.semaine_debut))}</p>
            </div>
          ) : (
            <WeekNav weekStart={weekStart} onChange={setWeekStart} />
          )}
        </div>
      </div>

      {publie && <div className="alert alert-info">Cet emploi du temps est publié : il est en lecture seule. Les changements passent par les demandes des enseignants.</div>}

      {!publie && nbEnAttente > 0 && (
        <div className="alert alert-warning">
          {nbEnAttente} séance(s) « En attente » : l’enseignant n’a rien déclaré sur ce créneau et doit confirmer.
          La publication sera refusée tant qu’il n’a pas répondu (ou annulez la séance).
        </div>
      )}
      {groupes.error && <ErrorState error={groupes.error} onRetry={groupes.reload} />}
      {edt.loading && <Loader />}
      {edt.error && <ErrorState error={edt.error} onRetry={edt.reload} />}
      {e && (
        <WeekGrid
          weekStart={weekStart}
          items={seances}
          getStart={(s) => s.debut}
          cellStyle={(di, ci) => ({ background: fondDisponibilite(disposList, di, CRENEAUX[ci], new Date(weekStart.getTime() + di * 86400000)).bg })}
          renderItem={(s) => {
            const { mod, cible, lieu, ens } = libelleSeance(s);
            return (
              <div
                className={`ev-solid ${s.en_ligne ? 'online' : ''} ${s.statut === 'EN_ATTENTE' ? 'pending' : ''}`}
                style={s.statut === 'ANNULEE' ? { opacity: 0.5, textDecoration: 'line-through' } : undefined}
                title={s.statut === 'EN_ATTENTE' ? 'En attente de la réponse de l’enseignant' : undefined}
                onClick={() => setDetail(s)}
              >
                {s.statut === 'EN_ATTENTE' && <span className="ev-pending-label">En attente</span>}
                <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: 10, opacity: 0.95 }}>
                  <span>{s.type_seance}</span>
                  <span>{s.en_ligne ? 'EN LIGNE' : 'PRÉSENTIEL'}</span>
                </div>
                <div style={{ fontWeight: 700, fontSize: 11.5, marginTop: 2 }}>{mod?.intitule || `Module ${s.module_id}`}</div>
                <div style={{ fontSize: 10.5, opacity: 0.92, marginTop: 2 }}>{cible}</div>
                <div style={{ fontSize: 10.5, opacity: 0.92, marginTop: 2 }}>{nomComplet(ens)} • <strong>{lieu}</strong></div>
              </div>
            );
          }}
          renderEmpty={(di, ci, date, hasItems) => {
            if (publie) return hasItems ? null : <span style={{ color: '#cbd5e1' }}>—</span>;
            const f = fondDisponibilite(disposList, di, CRENEAUX[ci], date);
            return (
              <button type="button" className={`slot-add ${hasItems ? 'compact' : ''}`} onClick={() => setNouvelle({ date, creneau: CRENEAUX[ci] })}>
                {f.statut === 'INDISPONIBLE' ? f.label : f.label ? `+ Planifier (${f.label})` : '+ Planifier'}
              </button>
            );
          }}
        />
      )}

      {nouvelle && e && !groupes.error && (
        <NouvelleSeanceModal
          edt={e}
          promotion={promotion}
          date={nouvelle.date}
          creneau={nouvelle.creneau}
          modules={modules.data || []}
          groupes={groupes.data || []}
          enseignantParDefaut={ensFiltre}
          dispos={disposList}
          onClose={() => setNouvelle(null)}
          onCreated={() => {
            setNouvelle(null);
            edt.reload();
          }}
        />
      )}

      {creationModal}

      <Modal
        open={suppressionOpen && e?.statut === 'BROUILLON'}
        onClose={() => setSuppressionOpen(false)}
        title="Supprimer le brouillon ?"
        subtitle="Cette action supprimera également les séances, demandes et propositions associées. Les séries encore utilisées par d’autres séances seront conservées."
      >
        <div className="form-actions" style={{ marginTop: 16 }}>
          <button type="button" className="btn btn-outline" onClick={() => setSuppressionOpen(false)}>
            Annuler
          </button>
          <button type="button" className="btn btn-danger-soft" onClick={supprimerBrouillon}>
            Supprimer le brouillon
          </button>
        </div>
      </Modal>

      <Modal open={Boolean(detail)} onClose={() => setDetail(null)} title="Détail de la séance">
        {detail && (() => {
          const { mod, cible, lieu, ens } = libelleSeance(detail);
          return (
            <div className="stack" style={{ marginTop: 12 }}>
              <div className="row">
                <span className="badge badge-primary">{detail.type_seance}</span>
                <span className={`badge ${detail.en_ligne ? 'badge-success' : 'badge-neutral'}`}>{detail.en_ligne ? 'En ligne' : 'Présentiel'}</span>
                <span className={`badge ${detail.statut === 'EN_ATTENTE' ? 'badge-warning' : 'badge-neutral'}`}>
                  {detail.statut === 'EN_ATTENTE' ? 'En attente de l’enseignant' : detail.statut}
                </span>
              </div>
              <p style={{ fontWeight: 700 }}>{mod?.intitule || `Module ${detail.module_id}`}</p>
              <p className="page-sub">{JOURS[(new Date(detail.debut).getDay() + 6) % 7]} {formatDate(detail.debut)} • {formatPlage(detail.debut, detail.fin)}</p>
              {detail.en_ligne && detail.statut !== 'ANNULEE' && <LienVisio lien={detail.lien_visio} copier />}
              <p style={{ fontSize: 13 }}>{cible} • {nomComplet(ens)} • <strong>{lieu}</strong></p>
              <div className="form-actions" style={{ marginTop: 8 }}>
                <button type="button" className="btn btn-outline" onClick={() => setDetail(null)}>Fermer</button>
                {detail.statut !== 'ANNULEE' && !detail.en_ligne && (
                  <button type="button" className="btn btn-soft" onClick={() => actionSeance(detail, 'en-ligne')}>Passer en ligne</button>
                )}
                {detail.statut !== 'ANNULEE' && (
                  <button type="button" className="btn btn-accent" onClick={() => actionSeance(detail, 'annuler')}>Annuler la séance</button>
                )}
              </div>
            </div>
          );
        })()}
      </Modal>
    </>
  );
}