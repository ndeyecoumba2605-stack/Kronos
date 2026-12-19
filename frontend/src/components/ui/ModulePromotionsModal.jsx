import React, { useState } from 'react';
import api, { apiErrorMessage } from '../../services/api';
import { useToast } from './Toast';
import Modal from './Modal';

/**
 * Promotions qui suivent un module.
 * PUT /modules/{id}/promotions { promotion_ids: [1, 2] } (liste vide = toutes les promotions).
 * Le 422 (promotion déjà planifiée sur ce module) est affiché tel quel.
 */
export default function ModulePromotionsModal({ module, promotions, onClose, onSaved }) {
  const toast = useToast();
  const [choix, setChoix] = useState((module.promotion_ids || []).map(Number));
  const [envoi, setEnvoi] = useState(false);
  const [erreur, setErreur] = useState('');

  function basculer(id) {
    setChoix((c) => (c.includes(id) ? c.filter((x) => x !== id) : [...c, id]));
  }

  async function enregistrer(e) {
    e.preventDefault();
    setErreur('');
    setEnvoi(true);
    try {
      await api.put(`/modules/${module.id}/promotions`, { promotion_ids: choix });
      toast('Promotions enregistrées', module.intitule, 'success');
      onSaved?.();
      onClose();
    } catch (err) {
      setErreur(apiErrorMessage(err)); // 422 : message du serveur tel quel
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <Modal
      open
      onClose={onClose}
      title="Promotions du module"
      subtitle={`${module.intitule} • aucune case cochée = ouvert à toutes les promotions`}
    >
      <form className="form" onSubmit={enregistrer}>
        <div className="stack">
          {promotions.length === 0 && <p className="page-sub">Cette filière n’a aucune promotion.</p>}
          {promotions.map((p) => (
            <label key={p.id} className="row" style={{ justifyContent: 'flex-start' }}>
              <input type="checkbox" checked={choix.includes(Number(p.id))} onChange={() => basculer(Number(p.id))} />
              <span>{p.nom} ({p.annee})</span>
            </label>
          ))}
        </div>
        {choix.length === 0 && <div className="alert alert-info">Le module sera visible dans toutes les promotions.</div>}
        {erreur && <div className="alert alert-error">{erreur}</div>}
        <div className="form-actions">
          <button type="button" className="btn btn-outline" onClick={onClose}>Annuler</button>
          <button type="submit" className="btn btn-primary" disabled={envoi}>{envoi ? 'Enregistrement…' : 'Enregistrer'}</button>
        </div>
      </form>
    </Modal>
  );
}