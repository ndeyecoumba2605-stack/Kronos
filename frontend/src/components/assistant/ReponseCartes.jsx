import React, { useState } from 'react';
import AppIcon from '../ui/AppIcons';
import { formatDate, formatPlage, lundiDepuis } from '../../utils/dates';

const VISIBLES = 5;

const liste = (donnees) => donnees?.salles || donnees?.seances || donnees?.volumes || donnees?.periodes || [];

export function aDesCartes(donnees) {
  return liste(donnees).length > 0;
}

const heures = (h) => `${Number(h || 0).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} h`;
const jour = (date) => new Date(date).toLocaleDateString('fr-FR', { weekday: 'short', day: '2-digit', month: '2-digit' });

function Ligne({ icon, titre, detail, fin, annulee }) {
  return (
    <div className={`asst-carte ${annulee ? 'asst-annulee' : ''}`}>
      <span className="asst-carte-icone"><AppIcon name={icon} size={18} /></span>
      <div>
        <strong>{titre}</strong>
        {detail && <small>{detail}</small>}
      </div>
      {fin && <span className="asst-carte-fin">{fin}</span>}
    </div>
  );
}

function Volume({ v }) {
  return (
    <div className="asst-volume">
      <strong>{v.module}</strong>
      <small>{v.filiere} · {v.promotion}</small>
      <div>
        {['cm', 'td', 'tp'].map((t) => (
          <p key={t}>
            <span>{t.toUpperCase()}</span>
            <b>{heures(v.restantes?.[t])}</b>
            <small>{heures(v.volumes?.[t])} par groupe</small>
          </p>
        ))}
      </div>
    </div>
  );
}

function carte(donnees, x, i) {
  if (donnees.salles) {
    return <Ligne key={i} icon="door" titre={x.numero} detail={x.equipements?.join(', ')} fin={`${x.capacite} places`} />;
  }
  if (donnees.seances) {
    const lieu = x.en_ligne ? 'En ligne' : x.salle ? `Salle ${x.salle}` : 'Salle à confirmer';
    return (
      <Ligne
        key={i}
        icon={x.en_ligne ? 'video' : 'calendar'}
        titre={x.titre || x.module}
        detail={`${jour(x.debut)} · ${formatPlage(x.debut, x.fin)}`}
        fin={x.annulee ? 'Annulée' : lieu}
        annulee={x.annulee}
      />
    );
  }
  if (donnees.volumes) return <Volume key={i} v={x} />;
  const debut = formatDate(lundiDepuis(x.debut));
  return (
    <Ligne
      key={i}
      icon="calendar"
      titre={x.libelle}
      detail={x.debut === x.fin ? debut : `Du ${debut} au ${formatDate(lundiDepuis(x.fin))}`}
      fin={x.type === 'VACANCES' ? 'Vacances' : 'Férié'}
    />
  );
}

// Salles, séances, volumes horaires ou jours fériés renvoyés par POST /assistant/ask (champ « donnees »).
export default function ReponseCartes({ donnees }) {
  const [tout, setTout] = useState(false);
  const elements = liste(donnees);
  const affiches = tout ? elements : elements.slice(0, VISIBLES);
  const reste = elements.length - affiches.length;
  return (
    <div className="asst-cartes">
      {affiches.map((x, i) => carte(donnees, x, i))}
      {reste > 0 && (
        <button type="button" className="asst-plus" onClick={() => setTout(true)}>
          Afficher {reste > 1 ? `les ${reste} autres` : 'le dernier'}
        </button>
      )}
    </div>
  );
}