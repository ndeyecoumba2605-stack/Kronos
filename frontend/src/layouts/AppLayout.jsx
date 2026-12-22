import React, { useCallback, useEffect, useState } from 'react';
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { MESSAGERIE_ROLES, NOTIFICATION_ROLES, menuFor, roleLabel } from '../config/roles';
import AppIcon from '../components/ui/AppIcons';
import AssistantPanel from '../components/assistant/AssistantPanel';
import api, { asList } from '../services/api';
import { usePolling } from '../hooks/usePolling';
import { EVENEMENT_NON_LUS, INTERVALLE_ACTUALISATION } from '../utils/messagerie';

function initiales(user) {
  const a = (user?.prenom || user?.nom || '?')[0] || '';
  const b = (user?.prenom ? user?.nom?.[0] : user?.nom?.[1]) || '';
  return `${a}${b}`;
}

export default function AppLayout() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [badges, setBadges] = useState({ notifications: 0, demandes: 0 });

  const role = user?.role;
  const menu = menuFor(role);
  const canNotif = NOTIFICATION_ROLES.includes(role);
  const canMessages = MESSAGERIE_ROLES.includes(role);
  const [messagesNonLus, setMessagesNonLus] = useState(0);
  const [assistantOuvert, setAssistantOuvert] = useState(false);
  const fermerAssistant = useCallback(() => setAssistantOuvert(false), []);

  // Badge « Messagerie » : GET /conversations/non-lus toutes les 5 s, sur toutes les pages,
  // en pause quand l'onglet est caché, et tout de suite quand la messagerie marque une conversation lue.
  const chargerNonLus = useCallback(async () => {
    if (!canMessages) return;
    try {
      const { data } = await api.get('/conversations/non-lus');
      setMessagesNonLus(Number(data?.total) || 0);
    } catch {
      // badge facultatif
    }
  }, [canMessages]);

  useEffect(() => {
    if (!canMessages) return undefined;
    chargerNonLus();
    window.addEventListener(EVENEMENT_NON_LUS, chargerNonLus);
    return () => window.removeEventListener(EVENEMENT_NON_LUS, chargerNonLus);
  }, [canMessages, chargerNonLus]);

  usePolling(chargerNonLus, INTERVALLE_ACTUALISATION, canMessages);
  const nonLusAffiches = canMessages ? messagesNonLus : 0;
  const compteurs = { ...badges, messages: nonLusAffiches };

  // Compteurs du menu (notifications non lues, demandes en attente).
  useEffect(() => {
    let active = true;
    async function loadBadges() {
      const next = { notifications: 0, demandes: 0 };
      try {
        if (canNotif) {
          const { data } = await api.get('/notifications');
          next.notifications = asList(data).filter((n) => !n.lue).length;
        }
        if (role === 'RESPONSABLE') {
          const { data } = await api.get('/demandes', { params: { statut: 'EN_ATTENTE' } });
          next.demandes = asList(data).length;
        }
      } catch {
        // compteurs facultatifs
      }
      if (active) setBadges(next);
    }
    loadBadges();
    return () => {
      active = false;
    };
  }, [role, canNotif, location.pathname]);

  async function handleLogout() {
    await logout();
    navigate('/login', { replace: true });
  }

  return (
    <div className="hz">
      <div className="app-shell">
        <aside className="sidebar">
          <div className="sidebar-head">
            <div className="brand">
              <div className="brand-logo"><AppIcon name="clock" size={18} /></div>
              <span className="font-heading brand-name">KRONOS</span>
            </div>
            <div className="brand-tag">
              <strong>UAM • Polytech</strong>
              <span className="badge badge-primary">Diamniadio</span>
            </div>
          </div>

          <nav className="sidebar-nav">
            {menu.map((item) => (item.action === 'assistant' ? (
              <button key="assistant" type="button" className={`nav-item ${assistantOuvert ? 'active' : ''}`} onClick={() => setAssistantOuvert(true)}>
                <span><AppIcon name={item.icon} /> <span>{item.label}</span></span>
              </button>
            ) : (
              <NavLink key={item.to} to={item.to} end={item.end} className={({ isActive }) => `nav-item ${isActive ? 'active' : ''}`}>
                <span><AppIcon name={item.icon} /> <span>{item.label}</span></span>
                {item.badgeKey && compteurs[item.badgeKey] > 0 && <span className="badge badge-solid">{compteurs[item.badgeKey]}</span>}
              </NavLink>
            )))}
          </nav>

          <div className="sidebar-foot">
            <button type="button" className="btn btn-danger-soft" onClick={handleLogout}>
              <AppIcon name="logout" size={14} /> Déconnexion
            </button>
          </div>
        </aside>

        <div className="main-wrap">
          <header className="topbar">
            <div className="topbar-brand">
              <AppIcon name="clock" size={18} /> <span className="font-heading">KRONOS</span>
              <span className="badge badge-primary hide-mobile" style={{ marginLeft: 8 }}>Espace {roleLabel(role)}</span>
            </div>

            <div className="topbar-right">
              <button type="button" className="icon-btn" onClick={() => setAssistantOuvert(true)} aria-label="Assistant" title="Assistant">
                <AppIcon name="sparkle" size={18} />
              </button>
              {canMessages && (
                <Link to="/messagerie" className="icon-btn" aria-label="Messagerie" title="Messagerie">
                  <AppIcon name="message" size={18} />
                  {nonLusAffiches > 0 && <span className="dot-count">{nonLusAffiches}</span>}
                </Link>
              )}
              {canNotif && (
                <Link to="/notifications" className="icon-btn" aria-label="Notifications">
                  <AppIcon name="bell" size={18} />
                  {badges.notifications > 0 && <span className="dot-count">{badges.notifications}</span>}
                </Link>
              )}
              <Link to="/profil" className="avatar-btn">
                <div className="avatar">{initiales(user)}</div>
                <div className="hide-mobile" style={{ lineHeight: 1.2 }}>
                  <div style={{ fontSize: 12, fontWeight: 600 }}>{[user?.prenom, user?.nom].filter(Boolean).join(' ')}</div>
                  <div style={{ fontSize: 10.5, color: 'var(--muted)' }}>{roleLabel(role)}</div>
                </div>
              </Link>
              <button type="button" className="icon-btn" onClick={handleLogout} aria-label="Déconnexion" title="Déconnexion">
                <AppIcon name="logout" size={18} />
              </button>
            </div>
          </header>

          <main className="content-area">
            <Outlet />
          </main>
        </div>

        <nav className="mobile-nav">
          {menu.slice(0, 5).map((item) => (item.action === 'assistant' ? (
            <button key="assistant" type="button" className={`mobile-nav-btn ${assistantOuvert ? 'active' : ''}`} onClick={() => setAssistantOuvert(true)}>
              <AppIcon name={item.icon} />
              <span>{item.label}</span>
            </button>
          ) : (
            <NavLink key={item.to} to={item.to} end={item.end} className={({ isActive }) => `mobile-nav-btn ${isActive ? 'active' : ''}`}>
              <AppIcon name={item.icon} />
              <span>{item.label.split(' ')[0]}</span>
            </NavLink>
          )))}
        </nav>

        <AssistantPanel open={assistantOuvert} onClose={fermerAssistant} prenom={user?.prenom} />
      </div>
    </div>
  );
}