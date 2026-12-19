import React, { useEffect, useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { addDays, libelleSemaine, startOfWeek, toISODate } from '../../utils/dates';

// Création d'un emploi du temps HEBDOMADAIRE (brouillon v1) pour une promotion d'une filière du responsable.
export default function NouvelEdtModal({ open, filieres, semestreParDefaut = '', onClose, onCreated }) {
  const toast = useToast();
  const [semestre, setSemestre] = useState(semestreParDefaut);
  const [filiereId, setFiliereId] = useState('');
  const [promotions, setPromotions] = useState([]);
  const [promotionId, setPromotionId] = useState('');
  const [jour, setJour] = useState(toISODate(addDays(startOfWeek(new Date()), 7)));
  const [envoi, setEnvoi] = useState(false);

  const filiereChoisie = filiereId || (filieres[0] ? String(filieres[0].id) : '');
  const lundi = startOfWeek(new Date(`${jour}T12:00:00`));

  // Promotions de la filière choisie.
  useEffect(() => {
    if (!open || !filiereChoisie) return undefined;
    let actif = true;
    setPromotions([]);
    setPromotionId('');
    api
      .get(`/filieres/${filiereChoisie}/promotions`)
      .then((r) => actif && setPromotions(asList(r.data)))
      .catch(() => actif && setPromotions([]));
    return () => {
      actif = false;
    };
  }, [open, filiereChoisie]);

  async function creer(e) {
    e.preventDefault();
    setEnvoi(true);
    try {
      const { data } = await api.post('/emplois-du-temps', {
        semestre: semestre.trim(),
        filiere_id: Number(filiereChoisie),
        promotion_id: Number(promotionId),
        semaine_debut: toISODate(lundi),
      });
      toast('Emploi du temps créé', `${libelleSemaine(lundi)} • brouillon prêt à être construit.`, 'success');
      onCreated?.(data);
    } catch (err) {
      // 422 : un emploi du temps existe déjà pour cette promotion et cette semaine.
      toast('Création impossible', apiErrorMessage(err), 'error');
    } finally {
      setEnvoi(false);
    }
  }

  return (
    <Modal open={open} onClose={onClose} title="Nouvel emploi du temps de la semaine" subtitle="Il est créé en brouillon (version 1). Planifiez les séances de la semaine puis publiez-le.">
      {filieres.length === 0 ? (
        <p className="page-sub" style={{ marginTop: 12 }}>Aucune filière ne vous est attribuée : demandez à l’administration de vous en confier une.</p>
      ) : (
        <form className="form" onSubmit={creer}>
          <div className="grid-2">
            <div>
              <label className="label">Filière</label>
              <select className="select" required value={filiereChoisie} onChange={(e) => setFiliereId(e.target.value)}>
                {filieres.map((f) => <option key={f.id} value={f.id}>{f.code ? `${f.code} — ` : ''}{f.nom}</option>)}
              </select>
            </div>
            <div>
              <label className="label">Promotion</label>
              <select className="select" required value={promotionId} onChange={(e) => setPromotionId(e.target.value)}>
                <option value="">{promotions.length ? 'Choisir une promotion' : 'Aucune promotion'}</option>
                {promotions.map((p) => <option key={p.id} value={p.id}>{p.nom} ({p.annee})</option>)}
              </select>
            </div>
          </div>
          <div className="grid-2">
            <div>
              <label className="label">Semaine (choisissez un jour)</label>
              <input className="input" type="date" required value={jour} onChange={(e) => setJour(e.target.value)} />
              <p style={{ fontSize: 11.5, color: 'var(--primary)', marginTop: 4, fontWeight: 600 }}>{libelleSemaine(lundi)}</p>
            </div>
            <div>
              <label className="label">Semestre</label>
              <input className="input" required maxLength={20} placeholder="Ex. : 2026-2027-S2" value={semestre} onChange={(e) => setSemestre(e.target.value)} />
            </div>
          </div>
          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={onClose}>Annuler</button>
            <button type="submit" className="btn btn-primary" disabled={envoi || !promotionId}>{envoi ? 'Création…' : 'Créer le brouillon'}</button>
          </div>
        </form>
      )}
    </Modal>
  );
}