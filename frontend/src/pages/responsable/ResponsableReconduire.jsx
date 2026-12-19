import React, { useEffect, useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import WeekNav from '../../components/ui/WeekNav';
import { JOURS, addDays, dayIndex, formatDate, formatPlage, libelleSemaine, lundiDepuis, startOfWeek, toISODate } from '../../utils/dates';

const JOUR_MS = 24 * 60 * 60 * 1000;
const nomComplet = (u) => (u ? [u.prenom, u.nom].filter(Boolean).join(' ') : '—');

/**
 * Reconduction d'un emploi du temps hebdomadaire sur une ou plusieurs semaines.
 * Pour chaque semaine cible : création d'un brouillon (même filière ET même promotion que la source),
 * puis copie de chaque séance décalée de N semaines. Chaque séance repasse par les contrôles de l'API
 * (conflits salle / enseignant / étudiants, volumes horaires, disponibilités, module au programme).
 */
export default function ResponsableReconduire() {
  const { user } = useAuth();
  const toast = useToast();
  const [params, setParams] = useSearchParams();
  const [semaineSource, setSemaineSource] = useState(startOfWeek());
  const [premiereCible, setPremiereCible] = useState(null);
  const [nbSemaines, setNbSemaines] = useState(1);
  const [enCours, setEnCours] = useState(false);
  const [resultats, setResultats] = useState(null);

  const base = useApi(async () => {
    const [edts, filieres, enseignants] = await Promise.all([api.get('/emplois-du-temps'), api.get('/filieres'), api.get('/enseignants')]);
    const miennes = asList(filieres.data).filter((f) => Number(f.responsable_id) === Number(user.id));
    const promos = await Promise.all(
      miennes.map((f) => api.get(`/filieres/${f.id}/promotions`).then((r) => asList(r.data)).catch(() => [])),
    );
    return {
      edts: asList(edts.data),
      filieres: miennes,
      promotions: promos.flat(),
      enseignants: Object.fromEntries(asList(enseignants.data).map((u) => [Number(u.id), u])),
    };
  }, [user.id]);

  const edtId = params.get('edt') || (base.data?.edts[0] ? String(base.data.edts[0].id) : '');
  const source = useApi(() => (edtId ? api.get(`/emplois-du-temps/${edtId}`).then((r) => r.data) : Promise.resolve(null)), [edtId]);

  // Modules de la filière (toutes promotions, y compris ceux sans promotion) pour afficher les intitulés.
  const modules = useApi(async () => {
    if (!source.data) return {};
    const promos = asList((await api.get(`/filieres/${source.data.filiere_id}/promotions`)).data);
    const listes = await Promise.all(
      promos.map((p) => api.get(`/filieres/${source.data.filiere_id}/modules`, { params: { promotion_id: p.id, tous: 1 } }).then((r) => asList(r.data))),
    );
    return Object.fromEntries(listes.flat().map((m) => [Number(m.id), m]));
  }, [source.data?.id]);

  // Semaine source : celle de l'EDT hebdomadaire, sinon la semaine de sa première séance.
  useEffect(() => {
    const e = source.data;
    if (!e) return;
    let lundi = e.semaine_debut ? lundiDepuis(e.semaine_debut) : null;
    if (!lundi) {
      const premieres = [...(e.seances || [])].sort((a, b) => new Date(a.debut) - new Date(b.debut));
      lundi = startOfWeek(premieres[0] ? new Date(premieres[0].debut) : new Date());
    }
    setSemaineSource(lundi);
    setPremiereCible(addDays(lundi, 7));
    setResultats(null);
  }, [source.data?.id]);

  const seancesSource = useMemo(() => {
    const fin = addDays(semaineSource, 7);
    return (source.data?.seances || [])
      .filter((s) => s.statut !== 'ANNULEE' && new Date(s.debut) >= semaineSource && new Date(s.debut) < fin)
      .sort((a, b) => new Date(a.debut) - new Date(b.debut));
  }, [source.data, semaineSource]);

  const libelleModule = (s) => modules.data?.[Number(s.module_id)]?.intitule || `Module ${s.module_id}`;

  async function trouverOuCreerEdt(lundi) {
    // Même promotion que l'emploi du temps copié.
    const promotionId = source.data.promotion_id || null;
    try {
      const { data } = await api.post('/emplois-du-temps', {
        semestre: source.data.semestre,
        filiere_id: source.data.filiere_id,
        ...(promotionId ? { promotion_id: promotionId } : {}),
        semaine_debut: toISODate(lundi),
      });
      return { edt: data };
    } catch (err) {
      // 422 : un EDT existe déjà pour cette promotion et cette semaine : on le complète s'il est encore en brouillon.
      const { data } = await api.get('/emplois-du-temps', {
        params: { filiere_id: source.data.filiere_id, ...(promotionId ? { promotion_id: promotionId } : {}) },
      });
      const existant = asList(data).find((x) => x.semaine_debut && String(x.semaine_debut).slice(0, 10) === toISODate(lundi));
      if (existant && existant.statut === 'BROUILLON') return { edt: existant, existant: true };
      return { erreur: existant ? 'Un emploi du temps déjà publié existe pour cette semaine.' : apiErrorMessage(err) };
    }
  }

  async function reconduire() {
    if (!premiereCible || !seancesSource.length) return;
    setEnCours(true);
    const bilan = [];
    for (let k = 0; k < nbSemaines; k += 1) {
      const lundi = addDays(premiereCible, 7 * k);
      const decalage = Math.round((lundi - semaineSource) / JOUR_MS) * JOUR_MS;
      const cible = await trouverOuCreerEdt(lundi);
      const semaine = { lundi, edt: cible.edt, existant: cible.existant, erreur: cible.erreur, seances: [] };
      if (cible.edt) {
        for (const s of seancesSource) {
          const corps = {
            module_id: s.module_id,
            enseignant_id: s.enseignant_id,
            promotion_id: s.promotion_id,
            type_seance: s.type_seance,
            en_ligne: Boolean(s.en_ligne),
            salle_id: s.en_ligne ? null : s.salle_id,
            debut: new Date(new Date(s.debut).getTime() + decalage).toISOString(),
            fin: new Date(new Date(s.fin).getTime() + decalage).toISOString(),
          };
          if (s.groupe_ids?.length) corps.groupe_ids = s.groupe_ids;
          try {
            const { data: creee } = await api.post(`/emplois-du-temps/${cible.edt.id}/seances`, corps);
            // Sans disponibilité déclarée ce jour-là, la séance part en proposition à l'enseignant.
            const enAttente = Boolean(creee?.proposition) || creee?.statut === 'EN_ATTENTE';
            semaine.seances.push({ source: s, debut: corps.debut, fin: corps.fin, ok: true, enAttente });
          } catch (err) {
            const nonHabilite = err?.response?.data?.code === 'ENSEIGNANT_NON_HABILITE';
            semaine.seances.push({
              source: s,
              debut: corps.debut,
              fin: corps.fin,
              ok: false,
              nonHabilite,
              message: nonHabilite
                ? `Refusée : enseignant non habilité. ${apiErrorMessage(err)} Rattachez-le au module ou changez d’enseignant.`
                : apiErrorMessage(err),
            });
          }
        }
      }
      bilan.push(semaine);
      setResultats([...bilan]);
    }
    setEnCours(false);
    const toutes = bilan.flatMap((w) => w.seances);
    const confirmees = toutes.filter((x) => x.ok && !x.enAttente).length;
    const enAttente = toutes.filter((x) => x.enAttente).length;
    const refusees = toutes.filter((x) => !x.ok).length;
    toast(
      'Reconduction terminée',
      `${confirmees} confirmée(s), ${enAttente} en attente de l’enseignant, ${refusees} refusée(s). Vérifiez puis publiez chaque brouillon.`,
      refusees || enAttente ? 'warning' : 'success',
    );
    base.reload();
  }

  if (base.loading) return <Loader />;
  if (base.error) return <ErrorState error={base.error} onRetry={base.reload} />;
  if (!base.data.edts.length) return <EmptyState title="Aucun emploi du temps à reconduire" message="Créez d’abord un emploi du temps de semaine." />;

  const e = source.data;
  const filiere = base.data.filieres.find((f) => Number(f.id) === Number(e?.filiere_id));
  const nomPromo = (id) => base.data.promotions.find((p) => Number(p.id) === Number(id))?.nom;

  return (
    <>
      <PageHeader
        title="Reconduire l’emploi du temps"
        subtitle="Copie les séances d’une semaine sur les semaines suivantes, pour la même promotion. Chaque séance est revérifiée : conflits de salle, d’enseignant et d’étudiants, volumes CM / TD / TP, disponibilités."
      >
        <button type="button" className="btn btn-primary" disabled={enCours || !seancesSource.length || !premiereCible} onClick={reconduire}>
          {enCours ? 'Reconduction en cours…' : 'Appliquer la reconduction'}
        </button>
      </PageHeader>

      <div className="grid-2">
        <div className="card stack">
          <h2 style={{ fontSize: 15 }}>1. Semaine à reconduire</h2>
          <select className="select" value={edtId} onChange={(ev) => setParams({ edt: ev.target.value })}>
            {base.data.edts.map((x) => {
              const f = base.data.filieres.find((fi) => Number(fi.id) === Number(x.filiere_id));
              const quand = x.semaine_debut ? `Sem. du ${formatDate(lundiDepuis(x.semaine_debut))}` : x.semestre;
              const promo = nomPromo(x.promotion_id);
              return <option key={x.id} value={x.id}>{f?.code || f?.nom || 'Filière'}{promo ? ` • ${promo}` : ''} — {quand} ({x.statut})</option>;
            })}
          </select>
          {e?.promotion && <span className="badge badge-primary" style={{ alignSelf: 'flex-start' }}>Promotion : {e.promotion.nom}</span>}
          {e?.semaine_debut ? (
            <p style={{ fontSize: 13, fontWeight: 600 }}>{libelleSemaine(semaineSource)}</p>
          ) : (
            <WeekNav weekStart={semaineSource} onChange={(d) => { setSemaineSource(d); setPremiereCible(addDays(d, 7)); setResultats(null); }} />
          )}
          <span className="badge badge-primary" style={{ alignSelf: 'flex-start' }}>{seancesSource.length} séance(s) à copier</span>
        </div>

        <div className="card stack">
          <h2 style={{ fontSize: 15 }}>2. Semaines cibles</h2>
          {premiereCible && <WeekNav weekStart={premiereCible} onChange={(d) => { setPremiereCible(d); setResultats(null); }} />}
          <div className="row">
            <label className="label" style={{ margin: 0 }}>Nombre de semaines :</label>
            <input className="input" type="number" min={1} max={16} style={{ width: 90 }} value={nbSemaines} onChange={(ev) => setNbSemaines(Math.max(1, Math.min(16, Number(ev.target.value) || 1)))} />
          </div>
          {premiereCible && (
            <p className="page-sub" style={{ fontSize: 12 }}>
              Du {formatDate(premiereCible)} au {formatDate(addDays(premiereCible, 7 * (nbSemaines - 1) + 5))} • un brouillon par semaine.
            </p>
          )}
        </div>
      </div>

      {source.loading && <Loader />}
      {source.error && <ErrorState error={source.error} onRetry={source.reload} />}

      {!resultats && e && (
        <div className="card card-flush">
          {seancesSource.length === 0 && <div className="list-row"><span className="page-sub">Aucune séance dans cette semaine.</span></div>}
          {seancesSource.map((s) => (
            <div key={s.id} className="list-row">
              <div>
                <strong>{libelleModule(s)}</strong>
                <p style={{ fontSize: 12, color: 'var(--muted)' }}>
                  {JOURS[dayIndex(s.debut)]} • {formatPlage(s.debut, s.fin)} • {s.type_seance} • {nomComplet(base.data.enseignants[Number(s.enseignant_id)])} • {s.en_ligne ? 'En ligne' : 'Présentiel'}
                </p>
              </div>
              <span className="badge badge-neutral">À reconduire</span>
            </div>
          ))}
        </div>
      )}

      {resultats && (() => {
        const toutes = resultats.flatMap((w) => w.seances);
        const enAttente = toutes.filter((x) => x.enAttente).length;
        const refusees = toutes.filter((x) => !x.ok).length;
        const nonHabilites = toutes.filter((x) => x.nonHabilite).length;
        return (
          <div className="card row" style={{ padding: 14, gap: 8 }}>
            <strong style={{ fontSize: 13 }}>Bilan :</strong>
            <span className="badge badge-success">{toutes.length - enAttente - refusees} confirmée(s)</span>
            <span className="badge badge-warning">{enAttente} en attente</span>
            <span className="badge badge-accent">{refusees} refusée(s){nonHabilites ? `, dont ${nonHabilites} enseignant non habilité` : ''}</span>
            {enAttente > 0 && <span className="page-sub">Les séances en attente bloquent la publication jusqu’à la réponse de l’enseignant.</span>}
          </div>
        );
      })()}

      {resultats && resultats.map((w) => (
        <div key={toISODate(w.lundi)} className="card card-flush">
          <div className="list-row" style={{ background: 'var(--bg-light)' }}>
            <div>
              <strong>{libelleSemaine(w.lundi)}</strong>
              {w.existant && <span className="badge badge-warning" style={{ marginLeft: 8 }}>Brouillon existant complété</span>}
            </div>
            {w.edt && <Link to={`/responsable/emploi-du-temps?edt=${w.edt.id}`} className="btn btn-outline btn-sm">Ouvrir le brouillon</Link>}
          </div>
          {w.erreur && <div className="list-row"><span className="alert alert-error" style={{ width: '100%' }}>{w.erreur}</span></div>}
          {w.seances.map((r) => (
            <div key={r.source.id} className="list-row">
              <div>
                <strong>{libelleModule(r.source)}</strong>
                <p style={{ fontSize: 12, color: 'var(--muted)' }}>
                  {JOURS[dayIndex(r.debut)]} {formatDate(r.debut)} • {formatPlage(r.debut, r.fin)} • {r.source.type_seance}
                </p>
                {!r.ok && <p style={{ fontSize: 12, color: 'var(--accent)', marginTop: 2 }}>{r.message}</p>}
                {r.enAttente && <p style={{ fontSize: 12, color: '#926000', marginTop: 2 }}>Aucune disponibilité déclarée : proposition envoyée à l’enseignant pour confirmation.</p>}
              </div>
              <span className={`badge ${!r.ok ? 'badge-accent' : r.enAttente ? 'badge-warning' : 'badge-success'}`}>
                {!r.ok ? (r.nonHabilite ? 'Refusée (non habilité)' : 'Refusée') : r.enAttente ? 'En attente' : 'Reconduite'}
              </span>
            </div>
          ))}
        </div>
      ))}

      {filiere === undefined && e && <p className="page-sub">Filière : n° {e.filiere_id}</p>}
    </>
  );
}