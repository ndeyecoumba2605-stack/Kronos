import React, { useEffect, useRef, useState } from 'react';
import api, { apiErrorMessage } from '../../services/api';
import AppIcon from '../ui/AppIcons';
import ReponseCartes, { aDesCartes } from './ReponseCartes';

// Origine de la réponse : calculée par la plateforme (fiable) ou générée par l'IA (à vérifier).
const SOURCES = {
  REGLES: { label: 'Calculé par la plateforme', icon: 'check', className: 'asst-source asst-source-ok' },
  IA: { label: 'Réponse de l’IA, à vérifier', icon: 'sparkle', className: 'asst-source asst-source-ia' },
  QUOTA: { label: 'Limite atteinte', className: 'asst-source' },
  ERREUR: { label: 'Indisponible', className: 'asst-source' },
};

// Panneau flottant de l'assistant. Il reste monté dans AppLayout : la conversation
// est conservée quand on ferme le panneau ou qu'on change de page.
export default function AssistantPanel({ open, onClose, prenom }) {
  const dialogue = useRef(null);
  const fil = useRef(null);
  const champ = useRef(null);
  const suggestionsDemandees = useRef(false);
  // Change à chaque « Nouvelle conversation » : une réponse en retard est alors ignorée.
  const conversation = useRef(0);
  const [messages, setMessages] = useState([]);
  const [question, setQuestion] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const [suggestions, setSuggestions] = useState([]);
  const [large, setLarge] = useState(false);

  // <dialog> natif : la touche Échap et le maintien du focus sont gérés par le navigateur.
  useEffect(() => {
    const d = dialogue.current;
    if (open && !d.open) {
      d.showModal();
      champ.current?.focus();
    } else if (!open && d.open) {
      d.close();
    }
    if (open && !suggestionsDemandees.current) {
      suggestionsDemandees.current = true;
      api.get('/assistant/suggestions')
        .then((r) => setSuggestions(r.data?.data || []))
        .catch(() => { suggestionsDemandees.current = false; });
    }
  }, [open]);

  // La dernière question remonte en haut du fil, pour lire la réponse depuis son début.
  useEffect(() => {
    const questions = fil.current?.querySelectorAll('.asst-moi');
    const derniere = questions?.[questions.length - 1];
    if (derniere) fil.current.scrollTo({ top: derniere.offsetTop - 16, behavior: 'smooth' });
  }, [messages, envoi, open]);

  async function envoyer(texte) {
    const q = (texte ?? question).trim();
    if (q.length < 2 || envoi) return;
    const numero = conversation.current;
    setMessages((m) => [...m, { role: 'user', texte: q }]);
    setQuestion('');
    setEnvoi(true);
    let reponse;
    try {
      const { data } = await api.post('/assistant/ask', { question: q });
      reponse = { role: 'assistant', texte: data.reponse, source: data.source, donnees: data.donnees };
    } catch (err) {
      const trop = err.response?.status === 429;
      reponse = {
        role: 'assistant',
        texte: trop ? 'Trop de questions en peu de temps. Patientez une minute avant de réessayer.' : apiErrorMessage(err),
        source: 'ERREUR',
      };
    }
    if (numero !== conversation.current) return;
    setMessages((m) => [...m, reponse]);
    setEnvoi(false);
  }

  function nouvelleConversation() {
    conversation.current += 1;
    setMessages([]);
    setEnvoi(false);
    setQuestion('');
    champ.current?.focus();
  }

  function touche(e) {
    // Entrée envoie, Maj+Entrée passe à la ligne.
    if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) {
      e.preventDefault();
      envoyer();
    }
  }

  const vide = messages.length === 0;

  return (
    <dialog
      ref={dialogue}
      className={`asst ${large ? 'asst-large' : ''}`}
      aria-labelledby="asst-titre"
      onClose={onClose}
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) onClose();
      }}
    >
      <div className="asst-cadre">
        <header className="asst-tete">
          <Cadran />
          <div>
            <h2 id="asst-titre">Assistant Kronos</h2>
            <p>{prenom ? `Bonjour ${prenom}, je vous écoute.` : 'Bonjour, je vous écoute.'}</p>
          </div>
          <div className="asst-actions">
            {!vide && (
              <button type="button" onClick={nouvelleConversation} aria-label="Nouvelle conversation" title="Nouvelle conversation">
                <AppIcon name="refresh" size={17} />
              </button>
            )}
            <button type="button" className="asst-agrandir" onClick={() => setLarge((l) => !l)} aria-label={large ? 'Réduire' : 'Agrandir'} title={large ? 'Réduire' : 'Agrandir'}>
              <AppIcon name={large ? 'shrink' : 'expand'} size={17} />
            </button>
            <button type="button" onClick={onClose} aria-label="Fermer l’assistant" title="Fermer">
              <AppIcon name="close" size={19} />
            </button>
          </div>
        </header>

        <div className="asst-fil" ref={fil} aria-live="polite">
          {vide && (
            <div className="asst-accueil">
              <p>Je peux vous donner votre planning, les salles libres, les heures restantes d’un module ou les prochains jours fériés, et vous expliquer le fonctionnement de Kronos.</p>
              {suggestions.map((s) => (
                <button key={s} type="button" className="asst-question" onClick={() => envoyer(s)}>
                  <span>{s}</span>
                  <AppIcon name="chevronRight" size={16} />
                </button>
              ))}
            </div>
          )}

          {messages.map((m, i) => (m.role === 'user' ? (
            <div key={i} className="asst-moi">{m.texte}</div>
          ) : (
            <Reponse key={i} message={m} />
          )))}

          {envoi && (
            <div className="asst-bot">
              <span className="asst-avatar"><AppIcon name="sparkle" size={18} /></span>
              <div className="asst-points" role="status" aria-label="L’assistant réfléchit"><i /><i /><i /></div>
            </div>
          )}
        </div>

        <footer className="asst-pied">
          {!vide && suggestions.length > 0 && (
            <div className="asst-puces">
              {suggestions.map((s) => (
                <button key={s} type="button" disabled={envoi} onClick={() => envoyer(s)}>{s}</button>
              ))}
            </div>
          )}
          <div className="asst-saisie">
            <textarea
              ref={champ}
              rows={1}
              maxLength={500}
              value={question}
              placeholder="Écrivez votre question…"
              aria-label="Votre question"
              onChange={(e) => setQuestion(e.target.value)}
              onKeyDown={touche}
            />
            <button type="button" disabled={envoi || question.trim().length < 2} onClick={() => envoyer()} aria-label="Envoyer" title="Envoyer">
              <AppIcon name="send" size={18} />
            </button>
          </div>
          <p className="asst-note">
            {question.length > 400 ? `${question.length} / 500 caractères` : 'L’IA peut se tromper : vérifiez les informations importantes.'}
          </p>
        </footer>
      </div>
    </dialog>
  );
}

function Reponse({ message }) {
  const source = SOURCES[message.source];
  const cartes = aDesCartes(message.donnees);
  // Avec des cartes, on garde seulement la première ligne du texte : le détail est dans les cartes.
  const texte = cartes ? message.texte.split('\n')[0] : String(message.texte || '').replace(/\*\*(.+?)\*\*/g, '$1');
  return (
    <div className="asst-bot">
      <span className="asst-avatar"><AppIcon name="sparkle" size={18} /></span>
      <div className="asst-reponse">
        <p className={cartes ? 'asst-titre-cartes' : undefined}>{texte}</p>
        {cartes && <ReponseCartes donnees={message.donnees} />}
        {source && (
          <span className={source.className}>
            {source.icon && <AppIcon name={source.icon} size={13} />} {source.label}
          </span>
        )}
      </div>
    </div>
  );
}

// Le cadran, motif de Kronos.
function Cadran() {
  return (
    <svg className="asst-cadran" viewBox="0 0 200 200" aria-hidden="true">
      <circle cx="100" cy="100" r="97" fill="#fff" fillOpacity="0.07" />
      <circle cx="100" cy="100" r="66" fill="#fff" fillOpacity="0.07" />
      <path d="M100 100V34a66 66 0 0 1 57.2 33z" fill="#f3c9a8" />
      {Array.from({ length: 12 }, (_, i) => (
        <line key={i} x1="100" y1="9" x2="100" y2="21" stroke="#fff" strokeOpacity="0.75" strokeWidth="3" strokeLinecap="round" transform={`rotate(${i * 30} 100 100)`} />
      ))}
      <path d="M100 42v58l36-21" fill="none" stroke="#fff" strokeWidth="6" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}