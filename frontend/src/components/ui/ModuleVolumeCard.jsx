import React, { useEffect, useState } from 'react';
import api, { apiErrorMessage } from '../../services/api';
import { useToast } from './Toast';
import ModuleEnseignantsModal from './ModuleEnseignantsModal';
import ModulePromotionsModal from './ModulePromotionsModal';

// Résumé des enseignants rattachés au module (visible par l'admin et le responsable).
function EnseignantsRattaches({ module, peutModifier }) {
  const [liste, setListe] = useState(null);
  const [erreur, setErreur] = useState(false);
  const [ouvert, setOuvert] = useState(false);
  const [version, setVersion] = useState(0);

  useEffect(() => {
    let actif = true;
    setErreur(false);
    api
      .get(`/modules/${module.id}/enseignants`)
      .then((r) => actif && setListe(Array.isArray(r.data?.data) ? r.data.data : []))
      .catch(() => actif && setErreur(true));
    return () => {
      actif = false;
    };
  }, [module, version]); // "module" change à chaque rechargement de la liste

  return (
    <div className="vol-box">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, marginBottom: 6 }}>
        <span style={{ fontWeight: 700, fontSize: 12 }}>Enseignants habilités</span>
        {peutModifier && (
          <button type="button" className="btn btn-sm btn-outline" onClick={() => setOuvert(true)}>
            Gérer les enseignants
          </button>
        )}
      </div>
      {erreur && <p style={{ fontSize: 11, color: 'var(--accent)' }}>Impossible de charger les enseignants.</p>}
      {!erreur && liste === null && <p style={{ fontSize: 11, color: 'var(--muted)' }}>Chargement…</p>}
      {!erreur && liste?.length === 0 && (
        <p style={{ fontSize: 11, fontWeight: 600, color: '#926000' }}>
          Aucun enseignant rattaché : rattachez-en au moins un avant de programmer une séance.
        </p>
      )}
      {!erreur && liste?.length > 0 && (
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
          {liste.map((e) => (
            <span key={e.id} className="badge badge-neutral">
              {[e.prenom, e.nom].filter(Boolean).join(' ')} · {(e.types || []).join(' / ')}
            </span>
          ))}
        </div>
      )}
      {ouvert && (
        <ModuleEnseignantsModal
          module={module}
          onClose={() => setOuvert(false)}
          onSaved={() => setVersion((v) => v + 1)}
        />
      )}
    </div>
  );
}

// Promotions qui suivent le module (programme). Liste vide = ouvert à toutes les promotions.
function PromotionsDuModule({ module, peutModifier }) {
  const [liste, setListe] = useState(null);
  const [erreur, setErreur] = useState(false);
  const [ouvert, setOuvert] = useState(false);
  const [version, setVersion] = useState(0);

  useEffect(() => {
    let actif = true;
    setErreur(false);
    api
      .get(`/modules/${module.id}/promotions`)
      .then((r) => actif && setListe(Array.isArray(r.data?.data) ? r.data.data : []))
      .catch(() => actif && setErreur(true));
    return () => {
      actif = false;
    };
  }, [module, version]);

  return (
    <div className="vol-box">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, marginBottom: 6 }}>
        <span style={{ fontWeight: 700, fontSize: 12 }}>Promotions concernées</span>
        {peutModifier && (
          <button type="button" className="btn btn-sm btn-outline" onClick={() => setOuvert(true)}>
            Gérer les promotions
          </button>
        )}
      </div>
      {erreur && <p style={{ fontSize: 11, color: 'var(--accent)' }}>Impossible de charger les promotions.</p>}
      {!erreur && liste === null && <p style={{ fontSize: 11, color: 'var(--muted)' }}>Chargement…</p>}
      {!erreur && liste?.length === 0 && <span className="badge badge-warning">Toutes les promotions</span>}
      {!erreur && liste?.length > 0 && (
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 6 }}>
          {liste.map((p) => <span key={p.id} className="badge badge-primary">{p.nom} ({p.annee})</span>)}
        </div>
      )}
      {ouvert && (
        <ModulePromotionsModal module={module} onClose={() => setOuvert(false)} onSaved={() => setVersion((v) => v + 1)} />
      )}
    </div>
  );
}

export const SEMESTRES = ['S1', 'S2', 'S3', 'S4', 'S5', 'S6'];

function VolumeBlock({ label, hint, total, heuresProgrammees, restant }) {
  if (!total) return null;
  const programmePlanifie = Math.max(0, Number(heuresProgrammees ?? 0));
  const restantReel = Math.max(0, Number(restant ?? total));
  const programme = Math.min(total, programmePlanifie);
  const pct = Math.min(100, Math.round((programme / total) * 100));
  const full = programme >= total && restantReel <= 0;
  return (
    <div className="vol-box">
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', fontSize: 12, marginBottom: 6, gap: 8 }}>
        <span style={{ fontWeight: 700 }}>
          Volume {label} <span style={{ fontWeight: 500, color: 'var(--muted)' }}>({hint})</span>
        </span>
        <strong style={{ color: full ? 'var(--accent)' : 'var(--primary)' }}>{programme} h / {total} h</strong>
      </div>
      <div className="progress-track"><div className={`progress-fill ${full ? 'full' : ''}`} style={{ width: `${pct}%` }} /></div>
      <div style={{ fontSize: 11, color: '#475569', marginTop: 6 }}>
        Restant à planifier : <strong>{restantReel} h</strong>
      </div>
      {full && <p style={{ fontSize: 11, fontWeight: 600, color: 'var(--accent)', marginTop: 4 }}>Volume horaire {label} atteint.</p>}
    </div>
  );
}

// Carte module avec volumes CM / TD / TP séparés (données de ModulePayload).
export default function ModuleVolumeCard({ module, badge, editable = false, moduleEditable = false, onSaved }) {
  const toast = useToast();
  const [volumes, setVolumes] = useState({});
  const [editingModule, setEditingModule] = useState(false);
  const [moduleDraft, setModuleDraft] = useState({
    intitule: module.intitule || '',
    volume_cm: module.volume_cm || 0,
    volume_td: module.volume_td || 0,
    volume_tp: module.volume_tp || 0,
    duree_seance: module.duree_seance || 1,
    semestre: module.semestre || '',
  });
  const r = module.heures_restantes || {};
  const p = module.heures_programmees || {};
  const total = (module.volume_cm || 0) + (module.volume_td || 0) + (module.volume_tp || 0);

  useEffect(() => {
    setVolumes(Object.fromEntries((module.volumes_par_groupe || []).map((group) => [
      group.groupe_id,
      {
        volume_cm: group.volume_cm_prevu,
        volume_td: group.volume_td_prevu,
        volume_tp: group.volume_tp_prevu,
      },
    ])));
    setModuleDraft({
      intitule: module.intitule || '',
      volume_cm: module.volume_cm || 0,
      volume_td: module.volume_td || 0,
      volume_tp: module.volume_tp || 0,
      duree_seance: module.duree_seance || 1,
      semestre: module.semestre || '',
    });
  }, [module]);

  async function enregistrerModule(event) {
    event.preventDefault();
    try {
      await api.patch(`/modules/${module.id}`, {
        intitule: moduleDraft.intitule,
        volume_cm: Number(moduleDraft.volume_cm),
        volume_td: Number(moduleDraft.volume_td),
        volume_tp: Number(moduleDraft.volume_tp),
        duree_seance: Number(moduleDraft.duree_seance),
        semestre: moduleDraft.semestre || null,
      });
      toast('Module modifié', moduleDraft.intitule, 'success');
      setEditingModule(false);
      onSaved?.();
    } catch (error) {
      toast('Modification impossible', apiErrorMessage(error), 'error');
    }
  }

  async function enregistrerVolumes(event, groupId) {
    event.preventDefault();
    try {
      await api.patch(`/modules/${module.id}/groupes/${groupId}/volumes`, volumes[groupId]);
      const group = (module.volumes_par_groupe || []).find((item) => item.groupe_id === groupId);
      toast('Volumes mis à jour', group?.groupe_nom || `Groupe ${groupId}`, 'success');
      onSaved?.();
    } catch (error) {
      toast('Erreur', apiErrorMessage(error), 'error');
    }
  }

  return (
    <div className="card" style={{ padding: 16, display: 'flex', flexDirection: 'column', gap: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: 8 }}>
        <div>
          {badge && <span className="badge badge-primary">{badge}</span>}
          {module.semestre && <span className="badge badge-warning" style={{ marginLeft: 6 }}>{module.semestre}</span>}
          <h3 style={{ fontSize: 15, fontWeight: 700, marginTop: 4 }}>{module.intitule}</h3>
          <p style={{ fontSize: 12, color: 'var(--muted)' }}>Durée d’une séance : <strong>{module.duree_seance} h</strong></p>
        </div>
        <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
          <span className="badge badge-neutral">Total : {total} h</span>
          {moduleEditable && (
            <button type="button" className="btn btn-sm btn-outline" onClick={() => setEditingModule((value) => !value)}>
              {editingModule ? 'Fermer' : 'Modifier'}
            </button>
          )}
        </div>
      </div>
      {editingModule && (
        <form className="form" onSubmit={enregistrerModule}>
          <div><label className="label">Intitulé</label><input className="input" required value={moduleDraft.intitule} onChange={(event) => setModuleDraft({ ...moduleDraft, intitule: event.target.value })} /></div>
          <div>
            <label className="label">Semestre</label>
            <select className="select" value={moduleDraft.semestre} onChange={(event) => setModuleDraft({ ...moduleDraft, semestre: event.target.value })}>
              <option value="">Non précisé</option>
              {SEMESTRES.map((s) => <option key={s} value={s}>{s}</option>)}
            </select>
          </div>
          <div className="grid-4">
            {[['volume_cm', 'Volume CM (h)'], ['volume_td', 'Volume TD (h)'], ['volume_tp', 'Volume TP (h)'], ['duree_seance', 'Durée séance (h)']].map(([key, label]) => (
              <div key={key}>
                <label className="label">{label}</label>
                <input
                  className="input"
                  type="number"
                  min={key === 'duree_seance' ? 1 : 0}
                  required
                  value={moduleDraft[key]}
                  onChange={(event) => setModuleDraft({ ...moduleDraft, [key]: event.target.value })}
                />
              </div>
            ))}
          </div>
          <div className="form-actions" style={{ marginTop: 0 }}>
            <button type="button" className="btn btn-outline" onClick={() => setEditingModule(false)}>Annuler</button>
            <button type="submit" className="btn btn-primary">Enregistrer les modifications</button>
          </div>
        </form>
      )}
      {moduleEditable && <EnseignantsRattaches module={module} peutModifier={moduleEditable} />}
      {moduleEditable && <PromotionsDuModule module={module} peutModifier={moduleEditable} />}
      <VolumeBlock label="CM" hint="Par groupe" total={module.volume_cm} heuresProgrammees={p.cm} restant={r.cm} />
      <VolumeBlock label="TD" hint="Par groupe" total={module.volume_td} heuresProgrammees={p.td} restant={r.td} />
      <VolumeBlock label="TP" hint="Par groupe" total={module.volume_tp} heuresProgrammees={p.tp} restant={r.tp} />
      {(module.volumes_par_groupe || []).map((group) => {
        const draft = volumes[group.groupe_id] || {};
        return (
          <section key={group.groupe_id} className="card" style={{ padding: 12 }}>
            <h4 style={{ fontSize: 13, marginBottom: 8 }}>
              {group.groupe_nom} <span style={{ color: 'var(--muted)', fontWeight: 500 }}>({group.effectif} étudiants)</span>
            </h4>
            <p style={{ fontSize: 11, color: 'var(--muted)', marginBottom: 8 }}>
              CM {group.volume_cm_programme} h programmées · {group.volume_cm_restant} h restantes
              {' | '}TD {group.volume_td_programme} h programmées · {group.volume_td_restant} h restantes
              {' | '}TP {group.volume_tp_programme} h programmées · {group.volume_tp_restant} h restantes
            </p>
            {editable && (
              <form className="form" onSubmit={(event) => enregistrerVolumes(event, group.groupe_id)}>
                <div className="grid-3">
                  {['cm', 'td', 'tp'].map((type) => (
                    <label key={type} className="label">
                      Volume {type.toUpperCase()} (h)
                      <input
                        className="input"
                        type="number"
                        min="0"
                        required
                        value={draft[`volume_${type}`] ?? 0}
                        onChange={(event) => setVolumes((current) => ({
                          ...current,
                          [group.groupe_id]: {
                            ...current[group.groupe_id],
                            [`volume_${type}`]: Number(event.target.value),
                          },
                        }))}
                      />
                    </label>
                  ))}
                </div>
                <button type="submit" className="btn btn-sm btn-outline">Enregistrer les volumes</button>
              </form>
            )}
          </section>
        );
      })}
    </div>
  );
}