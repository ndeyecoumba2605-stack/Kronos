// =========================================================================
// Rôles KRONOS : chaque rôle a SON espace (préfixe d'URL) et SON menu.
// Un utilisateur ne voit que le menu de son rôle et toute URL d'un autre
// espace affiche « Accès refusé » (voir routes/guards.jsx).
// Les codes de rôle sont ceux de la base (table utilisateur.role).
// =========================================================================

export const ROLES = {
  ADMINISTRATEUR: 'ADMINISTRATEUR',
  RESPONSABLE: 'RESPONSABLE',
  ENSEIGNANT: 'ENSEIGNANT',
  ETUDIANT: 'ETUDIANT',
  SCOLARITE: 'SCOLARITE',
};

export const ROLE_CONFIG = {
  ETUDIANT: {
    label: 'Étudiant',
    base: '/etudiant',
    menu: [
      { to: '/etudiant', label: 'Accueil', icon: 'home', end: true },
      { to: '/etudiant/emploi-du-temps', label: 'Mon emploi du temps', icon: 'calendar' },
      { to: '/etudiant/salles', label: 'Salles', icon: 'door' },
      { to: '/messagerie', label: 'Messagerie', icon: 'message', badgeKey: 'messages' },
    ],
  },
  ENSEIGNANT: {
    label: 'Enseignant',
    base: '/enseignant',
    menu: [
      { to: '/enseignant', label: 'Accueil', icon: 'home', end: true },
      { to: '/enseignant/emploi-du-temps', label: 'Mon emploi du temps', icon: 'calendar' },
      { to: '/enseignant/disponibilites', label: 'Mes disponibilités', icon: 'clock' },
      { to: '/enseignant/demandes', label: 'Mes demandes', icon: 'inbox' },
      { to: '/enseignant/propositions', label: 'Propositions', icon: 'clock' },
      { to: '/enseignant/modules', label: 'Mes modules (CM/TD/TP)', icon: 'book' },
      { to: '/messagerie', label: 'Messagerie', icon: 'message', badgeKey: 'messages' },
    ],
  },
  RESPONSABLE: {
    label: 'Responsable de filière',
    base: '/responsable',
    menu: [
      { to: '/responsable', label: 'Tableau de bord', icon: 'home', end: true },
      { to: '/responsable/emploi-du-temps', label: 'Emploi du temps', icon: 'calendar' },
      { to: '/responsable/groupes', label: 'Groupes TP', icon: 'users' },
      { to: '/responsable/etudiants', label: 'Étudiants et délégués', icon: 'user' },
      { to: '/responsable/propositions', label: 'Propositions', icon: 'clock' },
      { to: '/responsable/demandes', label: 'Demandes à traiter', icon: 'inbox', badgeKey: 'demandes' },
      { to: '/responsable/reconduire', label: 'Reconduire un EDT', icon: 'refresh' },
      { to: '/responsable/modules', label: 'Modules (CM / TD / TP)', icon: 'book' },
      { to: '/responsable/disponibilites', label: 'Disponibilités', icon: 'users' },
      { to: '/responsable/salles', label: 'Salles', icon: 'door' },
      { to: '/messagerie', label: 'Messagerie', icon: 'message', badgeKey: 'messages' },
    ],
  },
  SCOLARITE: {
    label: 'Scolarité',
    base: '/scolarite',
    menu: [
      { to: '/scolarite', label: 'Occupation temps réel', icon: 'activity', end: true },
      { to: '/scolarite/salles', label: 'Salles', icon: 'door' },
      { to: '/scolarite/historique', label: 'Historique', icon: 'calendar' },
    ],
  },
  ADMINISTRATEUR: {
    label: 'Administration',
    base: '/admin',
    menu: [
      { to: '/admin', label: 'Tableau de bord', icon: 'home', end: true },
      { to: '/admin/utilisateurs', label: 'Utilisateurs et rôles', icon: 'users' },
      { to: '/admin/salles', label: 'Salles', icon: 'door' },
      { to: '/admin/referentiel', label: 'Référentiel & Modules', icon: 'book' },
      { to: '/admin/calendrier', label: 'Jours fériés & vacances', icon: 'calendar' },
      { to: '/admin/statistiques', label: 'Taux d’occupation', icon: 'activity' },
      { to: '/admin/import', label: 'Importer des données', icon: 'upload' },
    ],
  },
};

// Rôles autorisés par l'API sur GET /notifications (NotificationController).
export const NOTIFICATION_ROLES = ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT', 'ETUDIANT', 'SCOLARITE'];

// Rôles qui ont la messagerie (route /messagerie et badge des messages non lus).
export const MESSAGERIE_ROLES = ['RESPONSABLE', 'ENSEIGNANT', 'ETUDIANT'];

export function roleConfig(role) {
  return ROLE_CONFIG[role] || null;
}

export function roleLabel(role) {
  return ROLE_CONFIG[role]?.label || role || 'Inconnu';
}

export function homePathFor(role) {
  return ROLE_CONFIG[role]?.base || '/acces-refuse';
}

// Menu complet affiché dans la barre latérale : pages du rôle + pages communes.
export function menuFor(role) {
  const config = ROLE_CONFIG[role];
  if (!config) return [];
      // « action » au lieu de « to » : l'entrée ouvre le panneau de l'assistant sans changer de page.
    const common = [{ action: 'assistant', label: 'Assistant', icon: 'sparkle' }];
  if (NOTIFICATION_ROLES.includes(role)) {
    common.push({ to: '/notifications', label: 'Notifications', icon: 'bell', badgeKey: 'notifications' });
  }
  common.push({ to: '/profil', label: 'Mon profil', icon: 'user' });
  return [...config.menu, ...common];
}