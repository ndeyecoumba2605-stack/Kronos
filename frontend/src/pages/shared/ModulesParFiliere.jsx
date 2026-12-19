import React, { useEffect, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useAuth } from '../../context/AuthContext';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { EmptyState, ErrorState, Loader } from '../../components/ui/States';
import ModuleVolumeCard from '../../components/ui/ModuleVolumeCard';
import ModuleEnseignantsModal from '../../components/ui/ModuleEnseignantsModal';

const FORM_VIDE = { intitule: '', volume_cm: 0, volume_td: 0, volume_tp: 0, duree_seance: 2, promotion_ids: [] };

/**
 * Modules d'une filière avec volumes CM / TD / TP, rattachés à des promotions.
 * onlyMine = true : le responsable ne voit que les filières dont il est responsable.
 */
export default function ModulesParFiliere({ onlyMine = false }) {
  const { user } = useAuth();
  const toast = useToast();
  const [filiereId, setFiliereId] = useState('');
  const [promotionId, setPromotionId] = useState('');
  const [tous, setTous] = useState(false);
  const [open, setOpen] = useState(false);
  // Module tout juste créé : on enchaîne sur le rattachement des enseignants.
  const [moduleARattacher, setModuleARattacher] = useState(null);
  const [form, setForm] = useState(FORM_VIDE);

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

  // Se recharge à chaque changement de filière, de promotion ou de la case « tous ».
  const modules = useApi(
    () =>
      filiereId && promotionId
        ? api
            .get(`/filieres/${filiereId}/modules`, {
              params: { promotion_id: promotionId, ...(tous ? { tous: 1 } : {}) },
            })
            .then((r) => asList(r.data))
        : Promise.resolve([]),
    [filiereId, promotionId, tous],
  );

  function ouvrirAjout() {
    // La promotion actuellement choisie est cochée d'office.
    setForm({ ...FORM_VIDE, promotion_ids: promotionId ? [Number(promotionId)] : [] });
    setOpen(true);
  }

  function basculerPromotion(id) {
    setForm((f) => ({
      ...f,
      promotion_ids: f.promotion_ids.includes(id) ? f.promotion_ids.filter((x) => x !== id) : [...f.promotion_ids, id],
    }));
  }

  async function ajouterModule(e) {
    e.preventDefault();
    try {
      const { data: cree } = await api.post(`/filieres/${filiereId}/modules`, {
        ...form,
        volume_cm: Number(form.volume_cm),
        volume_td: Number(form.volume_td),
        volume_tp: Number(form.volume_tp),
        duree_seance: Number(form.duree_seance),
        promotion_ids: form.promotion_ids,
      });
      toast('Module ajouté', `${form.intitule} : rattachez maintenant ses enseignants.`, 'success');
      setOpen(false);
      if (cree?.id) setModuleARattacher(cree);
      setForm(FORM_VIDE);
      modules.reload();
    } catch (err) {
      toast('Erreur', apiErrorMessage(err), 'error');
    }
  }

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
          <label className="row" style={{ gap: 6, fontSize: 13 }}>
            <input type="checkbox" checked={tous} onChange={(e) => setTous(e.target.checked)} />
            Afficher tous les modules de la filière
          </label>
        </div>
        <button type="button" className="btn btn-primary" onClick={ouvrirAjout} disabled={!filiereId}>+ Ajouter un module</button>
      </div>

      {modules.loading && <Loader />}
      {modules.error && <ErrorState error={modules.error} onRetry={modules.reload} />}
      {modules.data && !modules.data.length && (
        <EmptyState
          title="Aucun module"
          message={promotionId ? 'Aucun module au programme de cette promotion. Cochez « Afficher tous les modules de la filière » pour en rattacher.' : 'Ajoutez une promotion pour voir les volumes.'}
        />
      )}
      {modules.data && modules.data.length > 0 && (
        <div className="grid-2">
          {modules.data.map((m) => (
            <ModuleVolumeCard
              key={m.id}
              module={m}
              badge={`Module n° ${m.id}`}
              promotions={promotions.data || []}
              editable={onlyMine && user.role === 'RESPONSABLE'}
              moduleEditable={user.role === 'ADMINISTRATEUR' || (onlyMine && user.role === 'RESPONSABLE')}
              onSaved={modules.reload}
            />
          ))}
        </div>
      )}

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
          <div className="grid-4">
            {[['volume_cm', 'Volume CM (h)'], ['volume_td', 'Volume TD (h)'], ['volume_tp', 'Volume TP (h)'], ['duree_seance', 'Durée séance (h)']].map(([k, l]) => (
              <div key={k}><label className="label">{l}</label><input className="input" type="number" min={k === 'duree_seance' ? 1 : 0} required value={form[k]} onChange={(e) => setForm({ ...form, [k]: e.target.value })} /></div>
            ))}
          </div>
          <div>
            <label className="label">Promotions concernées</label>
            <div className="stack">
              {(promotions.data || []).map((p) => (
                <label key={p.id} className="row" style={{ justifyContent: 'flex-start' }}>
                  <input
                    type="checkbox"
                    checked={form.promotion_ids.includes(Number(p.id))}
                    onChange={() => basculerPromotion(Number(p.id))}
                  />
                  <span>{p.nom} ({p.annee})</span>
                </label>
              ))}
            </div>
            <p className="page-sub">Aucune case cochée : le module est ouvert à toutes les promotions.</p>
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