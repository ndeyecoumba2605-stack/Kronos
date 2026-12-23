import React, { useState } from 'react';
import api, { apiErrorMessage, asList } from '../../services/api';
import { useApi } from '../../hooks/useApi';
import { useToast } from '../../components/ui/Toast';
import Modal from '../../components/ui/Modal';
import { EmptyState, ErrorState, Loader, PageHeader } from '../../components/ui/States';
import { TYPE_SALLE } from '../etudiant/EtudiantSalles';
import SallesLibresPage from '../shared/SallesLibresPage';

const VIDE = { numero: '', type: 'SALLE', capacite: 40, batiment: '', etage: 0, indication_acces: '', accessible_pmr: false };

export default function AdminSalles() {
  const toast = useToast();
  const [vue, setVue] = useState('LISTE');
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState(VIDE);
  const { data, loading, error, reload } = useApi(() => api.get('/salles').then((r) => asList(r.data)));

  async function ajouter(e) {
    e.preventDefault();
    try {
      await api.post('/salles', { ...form, capacite: Number(form.capacite), etage: form.etage === '' ? null : Number(form.etage) });
      toast('Salle ajoutée', form.numero, 'success');
      setOpen(false);
      setForm(VIDE);
      reload();
    } catch (err) {
      toast('Erreur', apiErrorMessage(err), 'error');
    }
  }

  async function desactiver(s) {
    try {
      await api.post(`/salles/${s.id}/desactiver`);
      toast('Salle retirée', `${s.numero} : ses occupations futures sont annulées.`, 'warning');
      reload();
    } catch (err) {
      toast('Erreur', apiErrorMessage(err), 'error');
    }
  }

  return (
    <>
      <PageHeader title="Salles réservables" subtitle="Ajout, retrait et disponibilité des salles physiques.">
        <button type="button" className={`btn ${vue === 'LISTE' ? 'btn-primary' : 'btn-outline'}`} onClick={() => setVue('LISTE')}>Toutes les salles</button>
        <button type="button" className={`btn ${vue === 'LIBRES' ? 'btn-primary' : 'btn-outline'}`} onClick={() => setVue('LIBRES')}>Libres par créneau</button>
        <button type="button" className="btn btn-success" onClick={() => setOpen(true)}>+ Ajouter une salle</button>
      </PageHeader>

      {vue === 'LIBRES' && <SallesLibresPage />}

      {vue === 'LISTE' && (
        <>
          {loading && <Loader />}
          {error && <ErrorState error={error} onRetry={reload} />}
          {data && !data.length && <EmptyState title="Aucune salle" />}
          {data && data.length > 0 && (
            <div className="grid-3">
              {data.map((s) => (
                <div key={s.id} className="card">
                  <div style={{ display: 'flex', justifyContent: 'space-between' }}>
                    <strong>{s.numero}</strong>
                    <span className={`badge ${s.actif ? 'badge-success' : 'badge-neutral'}`}>{s.actif ? 'Réservable' : 'Hors service'}</span>
                  </div>
                  <p style={{ fontSize: 12, color: 'var(--muted)', marginTop: 4 }}>
                    {s.batiment || 'Bâtiment —'} • Étage {s.etage ?? '—'} • <strong>{s.capacite} places</strong>
                  </p>
                  <p style={{ fontSize: 11.5, color: 'var(--primary)', marginTop: 6 }}>{TYPE_SALLE[s.type] || s.type}{s.accessible_pmr ? ' • Accessible PMR' : ''}</p>
                  {s.equipements?.length > 0 && (
                  <p style={{ fontSize: 11.5, color: 'var(--muted)', marginTop: 4 }}>
                    Équipements : {s.equipements.map((e) => e.nom).join(', ')}
                  </p>
                )}
                  {s.actif && (
                    <button type="button" className="btn btn-danger-soft btn-sm" style={{ marginTop: 10 }} onClick={() => desactiver(s)}>Retirer la salle</button>
                  )}
                </div>
              ))}
            </div>
          )}
        </>
      )}

      <Modal open={open} onClose={() => setOpen(false)} title="Ajouter une salle">
        <form className="form" onSubmit={ajouter}>
          <div className="grid-2">
            <div><label className="label">Numéro / nom</label><input className="input" required maxLength={30} value={form.numero} onChange={(e) => setForm({ ...form, numero: e.target.value })} /></div>
            <div>
              <label className="label">Type</label>
              <select className="select" value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value })}>
                {Object.entries(TYPE_SALLE).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
              </select>
            </div>
            <div><label className="label">Capacité</label><input className="input" type="number" min={1} required value={form.capacite} onChange={(e) => setForm({ ...form, capacite: e.target.value })} /></div>
            <div><label className="label">Bâtiment</label><input className="input" maxLength={60} value={form.batiment} onChange={(e) => setForm({ ...form, batiment: e.target.value })} /></div>
            <div><label className="label">Étage</label><input className="input" type="number" value={form.etage} onChange={(e) => setForm({ ...form, etage: e.target.value })} /></div>
            <div><label className="label">Indication d’accès</label><input className="input" maxLength={255} value={form.indication_acces} onChange={(e) => setForm({ ...form, indication_acces: e.target.value })} /></div>
          </div>
          <label style={{ fontSize: 12.5, display: 'flex', gap: 8, alignItems: 'center' }}>
            <input type="checkbox" checked={form.accessible_pmr} onChange={(e) => setForm({ ...form, accessible_pmr: e.target.checked })} /> Accessible PMR
          </label>
          <div className="form-actions">
            <button type="button" className="btn btn-outline" onClick={() => setOpen(false)}>Annuler</button>
            <button type="submit" className="btn btn-primary">Enregistrer</button>
          </div>
        </form>
      </Modal>
    </>
  );
}