import React, { useEffect, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { EmptyState, ErrorState, Loader } from '../../components/ui/States';
import ModuleVolumeCard, { SEMESTRES } from '../../components/ui/ModuleVolumeCard';
import ModuleEnseignantsModal from '../../components/ui/ModuleEnseignantsModal';

/**
 * Modules d'une filière avec volumes CM / TD / TP.
 * onlyMine = true : le responsable ne voit que les filières dont il est responsable.
 */
export default function ModulesParFiliere({ onlyMine = false }) {
  const { user } = useAuth();
  const toast = useToast();
  const [filiereId, setFiliereId] = useState('');
  const [promotionId, setPromotionId] = useState('');
  const [open, setOpen] = useState(false);
  // Par défaut, seuls les modules de la promotion choisie ; « tous » affiche la filière entière.
  const [tous, setTous] = useState(false);
  const [semestre, setSemestre] = useState(''); // filtre : '' = tous les semestres
  const [promotionsCochees, setPromotionsCochees] = useState([]);
  // Module tout juste créé : on enchaîne sur le rattachement des enseignants.
  const [moduleARattacher, setModuleARattacher] = useState(null);
  const [form, setForm] = useState({ intitule: '', volume_cm: 0, volume_td: 0, volume_tp: 0, duree_seance: 2, semestre: '' });

  const filieres = useApi(async () => {
    const list = asList((await api.get('/filieres')).data);
    return onlyMine ? list.filter((f) => Number(f.responsable_id) === Number(user.id)) : list;
  }, [onlyMine, user.id]);

  useEffect(() => {
    if (!filiereId && filieres.data?.length) setFiliereId(String(filieres.data[0].id));
  }, [filieres.data, filiereId]);

  const promotions = useApi(
    () => (filiereId ? api.get(`/filieres/${filiereId}/promotions`).then((r) => asList(r.data)) : Promise.resolve([])),
    [filiereId],
  );

  useEffect(() => {
    const list = promotions.data || [];
    if (list.length && !list.some((p) => String(p.id) === promotionId)) setPromotionId(String(list[0].id));
    if (!list.length) setPromotionId('');
  }, [promotions.data, promotionId]);

  const modules = useApi(
    () =>
      filiereId && promotionId
        ? api.get(`/filieres/${filiereId}/modules`, { params: { promotion_id: promotionId, ...(tous ? { tous: 1 } : {}) } }).then((r) => asList(r.data))
        : Promise.resolve([]),
    [filiereId, promotionId, tous],
  );

  async function ajouterModule(e) {
    e.preventDefault();
    try {
      const { data: cree } = await api.post(`/filieres/${filiereId}/modules`, {
        ...form,
        volume_cm: Number(form.volume_cm),
        volume_td: Number(form.volume_td),
        volume_tp: Number(form.volume_tp),
        duree_seance: Number(form.duree_seance),
        semestre: form.semestre || null,
        promotion_ids: promotionsCochees,
      });
      toast('Module ajouté', `${form.intitule} : rattachez maintenant ses enseignants.`, 'success');
      setOpen(false);
      if (cree?.id) setModuleARattacher(cree);
      setForm({ intitule: '', volume_cm: 0, volume_td: 0, volume_tp: 0, duree_seance: 2, semestre: '' });
      modules.reload();
    } catch (err) {
      toast('Erreur', apiErrorMessage(err), 'error');
    }
  }

  async function supprimerModule(m) {
    if (!window.confirm(`Supprimer définitivement le module « ${m.intitule} » ? Il sera retiré de toutes ses promotions, avec ses groupes propres et ses rattachements d’enseignants.`)) return;
    try {
      await api.delete(`/modules/${m.id}`);
      toast('Module supprimé', m.intitule, 'success');
      modules.reload();
    } catch (err) {
      toast('Suppression impossible', apiErrorMessage(err), 'error');
    }
  }

  // Le serveur trie par semestre ; on regroupe pour que la liste reste lisible.
  const visibles = (modules.data || []).filter((m) => !semestre || (semestre === 'AUCUN' ? !m.semestre : m.semestre === semestre));
  const groupes = [...new Set(visibles.map((m) => m.semestre || 'AUCUN'))].map((cle) => ({
    cle,
    titre: cle === 'AUCUN' ? 'Semestre non précisé' : `Semestre ${cle}`,
    modules: visibles.filter((m) => (m.semestre || 'AUCUN') === cle),
  }));

  if (filieres.loading) return <Loader />;
  if (filieres.error) return <ErrorState error={filieres.error} onRetry={filieres.reload} />;
  if (!filieres.data.length) {
    return <EmptyState title="Aucune filière" message={onlyMine ? 'Aucune filière ne vous est attribuée.' : 'Créez d’abord une filière.'} />;
  }

  return (
    <>
      <div className="card row-between" style={{ padding: 14 }}>
        <div className="row">
          <select className="select select-auto" value={filiereId} onChange={(e) => { setFiliereId(e.target.value); setPromotionId(''); }}>
            {filieres.data.map((f) => <option key={f.id} value={f.id}>{f.code ? `${f.code} — ` : ''}{f.nom}</option>)}
          </select>
          <select className="select select-auto" value={promotionId} onChange={(e) => setPromotionId(e.target.value)} disabled={!promotions.data?.length}>
            {(promotions.data || []).map((p) => <option key={p.id} value={p.id}>{p.nom} ({p.annee})</option>)}
            {!promotions.data?.length && <option value="">Aucune promotion</option>}
          </select>
          <select className="select select-auto" value={semestre} onChange={(e) => setSemestre(e.target.value)}>
            <option value="">Tous les semestres</option>
            {SEMESTRES.map((s) => <option key={s} value={s}>{s}</option>)}
            <option value="AUCUN">Sans semestre</option>
          </select>
        </div>
        <label className="row" style={{ gap: 6, fontSize: 13, cursor: 'pointer' }}>
          <input type="checkbox" checked={tous} onChange={(e) => setTous(e.target.checked)} />
          Afficher tous les modules de la filière
        </label>
        <button
          type="button"
          className="btn btn-primary"
          onClick={() => { setPromotionsCochees(promotionId ? [Number(promotionId)] : []); setOpen(true); }}
          disabled={!filiereId}
        >
          + Ajouter un module
        </button>
      </div>

      {modules.loading && <Loader />}
      {modules.error && <ErrorState error={modules.error} onRetry={modules.reload} />}
      {modules.data && !modules.data.length && <EmptyState title="Aucun module" message={promotionId ? 'Cette filière n’a pas encore de module.' : 'Ajoutez une promotion pour voir les volumes.'} />}
      {modules.data && modules.data.length > 0 && visibles.length === 0 && <EmptyState title="Aucun module" message="Aucun module pour ce semestre." />}
      {groupes.map((g) => (
        <section key={g.cle} style={{ marginTop: 18 }}>
          <h2 style={{ fontSize: 15, fontWeight: 700, marginBottom: 10 }}>
            {g.titre} <span className="badge badge-neutral" style={{ marginLeft: 6 }}>{g.modules.length} module(s)</span>
          </h2>
          <div className="grid-2">
            {g.modules.map((m) => (
              <div key={m.id} style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
                <ModuleVolumeCard
                  module={m}
                  badge={`Module n° ${m.id}`}
                  editable={onlyMine && user.role === 'RESPONSABLE'}
                  moduleEditable={user.role === 'ADMINISTRATEUR' || (onlyMine && user.role === 'RESPONSABLE')}
                  onSaved={modules.reload}
                />
                {(user.role === 'ADMINISTRATEUR' || (onlyMine && user.role === 'RESPONSABLE')) && (
                  <button type="button" className="btn btn-sm btn-outline" style={{ alignSelf: 'flex-end' }} onClick={() => supprimerModule(m)}>
                    Supprimer le module
                  </button>
                )}
              </div>
            ))}
          </div>
        </section>
      ))}

      {moduleARattacher && (
        <ModuleEnseignantsModal
          module={moduleARattacher}
          onClose={() => setModuleARattacher(null)}
          onSaved={modules.reload}
        />
      )}

      <Modal open={open} onClose={() => setOpen(false)} title="Ajouter un module" subtitle="Volumes horaires distincts CM / TD / TP.">
        <form className="form" onSubmit={ajouterModule}>
          <div><label className="label">Intitulé</label><input className="input" required value={form.intitule} onChange={(e) => setForm({ ...form, intitule: e.target.value })} /></div>
          <div>
            <label className="label">Semestre</label>
            <select className="select" value={form.semestre} onChange={(e) => setForm({ ...form, semestre: e.target.value })}>
              <option value="">Non précisé</option>
              {SEMESTRES.map((s) => <option key={s} value={s}>{s}</option>)}
            </select>
          </div>
          <div className="grid-4">
            {[['volume_cm', 'Volume CM (h)'], ['volume_td', 'Volume TD (h)'], ['volume_tp', 'Volume TP (h)'], ['duree_seance', 'Durée séance (h)']].map(([k, l]) => (
              <div key={k}><label className="label">{l}</label><input className="input" type="number" min={k === 'duree_seance' ? 1 : 0} required value={form[k]} onChange={(e) => setForm({ ...form, [k]: e.target.value })} /></div>
            ))}
          </div>
          <div>
            <label className="label">Promotions concernées</label>
            <div className="row" style={{ gap: 14, flexWrap: 'wrap' }}>
              {(promotions.data || []).map((p) => (
                <label key={p.id} className="row" style={{ gap: 6, cursor: 'pointer' }}>
                  <input
                    type="checkbox"
                    checked={promotionsCochees.includes(Number(p.id))}
                    onChange={() => setPromotionsCochees((c) => (c.includes(Number(p.id)) ? c.filter((x) => x !== Number(p.id)) : [...c, Number(p.id)]))}
                  />
                  {p.nom} ({p.annee})
                </label>
              ))}
            </div>
            <p className="page-sub" style={{ marginTop: 4 }}>Sans promotion cochée, le module est ouvert à toutes les promotions.</p>
          </div>
          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={() => setOpen(false)}>Annuler</button>
            <button type="submit" className="btn btn-primary">Enregistrer</button>
          </div>
        </form>
      </Modal>
    </>
  );
}