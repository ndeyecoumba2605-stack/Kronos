import React, { useEffect, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useToast } from './Toast';
import Modal from './Modal';
import { ErrorState, Loader } from './States';

/**
 * Promotions qui suivent un module.
 * GET /modules/{id}/promotions : liste actuelle (vide = module ouvert à toutes les promotions).
 * PUT /modules/{id}/promotions : remplace TOUTE la liste.
 */
export default function ModulePromotionsModal({ module, onClose, onSaved }) {
  const toast = useToast();
  const [promotions, setPromotions] = useState([]);
  const [choisies, setChoisies] = useState([]);
  const [chargement, setChargement] = useState(true);
  const [erreurChargement, setErreurChargement] = useState(null);
  const [envoi, setEnvoi] = useState(false);
  const [erreur, setErreur] = useState('');
  const [essai, setEssai] = useState(0);

  useEffect(() => {
    let actif = true;
    setChargement(true);
    setErreurChargement(null);
    Promise.all([api.get(`/filieres/${module.filiere_id}/promotions`), api.get(`/modules/${module.id}/promotions`)])
      .then(([toutes, rattachees]) => {
        if (!actif) return;
        setPromotions(asList(toutes.data));
        setChoisies(asList(rattachees.data).map((p) => Number(p.id)));
      })
      .catch((err) => actif && setErreurChargement(err))
      .finally(() => actif && setChargement(false));
    return () => {
      actif = false;
    };
  }, [module.id, module.filiere_id, essai]);

  const basculer = (id) => setChoisies((c) => (c.includes(id) ? c.filter((x) => x !== id) : [...c, id]));

  async function enregistrer() {
    setErreur('');
    setEnvoi(true);
    try {
      await api.put(`/modules/${module.id}/promotions`, { promotion_ids: choisies });
      toast('Programme mis à jour', choisies.length ? `${module.intitule} : ${choisies.length} promotion(s).` : `${module.intitule} : ouvert à toutes les promotions.`, 'success');
      onSaved?.();
      onClose();
    } catch (err) {
      setErreur(apiErrorMessage(err));
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <Modal
      open
      onClose={onClose}
      width={520}
      title={`Promotions du module « ${module.intitule} »`}
      subtitle="Ce module n’apparaît que dans les promotions cochées. Sans aucune case cochée, il reste ouvert à toutes les promotions de la filière."
    >
      {chargement && <Loader />}
      {erreurChargement && <ErrorState error={erreurChargement} onRetry={() => setEssai((n) => n + 1)} />}
      {!chargement && !erreurChargement && (
        <div className="form">
          {promotions.length === 0 && <p className="page-sub">Cette filière n’a pas encore de promotion.</p>}
          {promotions.map((p) => (
            <label key={p.id} className="row" style={{ gap: 10, cursor: 'pointer' }}>
              <input type="checkbox" checked={choisies.includes(Number(p.id))} onChange={() => basculer(Number(p.id))} />
              <span>{p.nom} <span style={{ color: 'var(--muted)' }}>({p.annee})</span></span>
            </label>
          ))}
          {erreur && <div className="alert alert-error"><strong>Refusé par le serveur :</strong> {erreur}</div>}
          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={onClose}>Annuler</button>
            <button type="button" className="btn btn-primary" disabled={envoi || promotions.length === 0} onClick={enregistrer}>
              {envoi ? 'Enregistrement…' : 'Enregistrer'}
            </button>
          </div>
        </div>
      )}
    </Modal>
  );
}