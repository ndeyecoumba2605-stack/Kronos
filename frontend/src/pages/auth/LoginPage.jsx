import React, { useState } from 'react';
import { useAuth } from '../../context/AuthContext';
import campusUrl from '../../assets/kronos-campus.jpg';
import './LoginPage.css';

// Mettre true le jour où le backend gère l'accès institutionnel.
const ACCES_INSTITUTIONNEL = false;

/* Icônes réutilisées dans la page */
function Icones() {
  return (
    <svg width="0" height="0" style={{ position: 'absolute' }} aria-hidden="true">
      <defs>
        <symbol id="cx-cap" viewBox="0 0 64 46">
          <path
            fill="currentColor"
            d="M32 1 1 14l31 13 31-13zM14 23v11c0 5 9 9 18 9s18-4 18-9V23l-18 8zM57 18l3-1v13a3 3 0 1 1-3 0z"
          />
        </symbol>
        <symbol id="cx-people" viewBox="0 0 48 34">
          <g fill="currentColor">
            <circle cx="24" cy="8" r="7" />
            <path d="M12 33v-6c0-6 5-10 12-10s12 4 12 10v6z" />
            <circle cx="8" cy="12" r="5" />
            <circle cx="40" cy="12" r="5" />
            <path d="M0 30v-4c0-5 3-8 8-8 2 0 3 0 4 1-2 2-3 5-3 8v3zM48 30v-4c0-5-3-8-8-8-2 0-3 0-4 1 2 2 3 5 3 8v3z" />
          </g>
        </symbol>
        <symbol id="cx-torch" viewBox="0 0 30 46">
          <g fill="currentColor">
            <path d="M16 0c1 6 8 8 6 16-1 4-5 5-7 5s-7-1-7-7c0-4 3-5 3-8 2 1 3 3 3 5 2-3 3-7 2-11z" />
            <path d="M5 23h20v4H5zM9 29h12l-3 7h-6zM12 37h6l-1 9h-4z" />
          </g>
        </symbol>
      </defs>
    </svg>
  );
}

/* Partie gauche : photo du campus, vagues bleu et or, slogan et valeurs */
function Scene() {
  return (
    <>
      <div className="scene">
        <svg
          viewBox="0 0 980 848"
          preserveAspectRatio="xMaxYMax slice"
          role="img"
          aria-label="Fresque d’Amadou Mahtar Mbow sur le campus de l’université"
        >
          <image href={campusUrl} width="980" height="848" />
          <g className="w1">
            <path
              d="M0 652C60 654 110 666 160 682C270 717 400 770 500 800C600 834 690 834 745 803C800 772 822 735 838 690V848H0Z"
              fill="#f0b545"
            />
            <path
              d="M0 679C70 682 130 697 200 716C300 744 400 776 480 800C590 838 690 850 765 812C790 798 806 784 818 764V848H0Z"
              fill="#0a69a0"
            />
            <path
              d="M0 690C80 690 150 706 220 727C310 753 400 780 480 803C590 838 690 850 765 814C790 800 806 786 820 766V848H0Z"
              fill="#07587f"
            />
          </g>
          <g className="w2">
            <path
              d="M0 632C120 636 230 650 320 678C430 714 520 768 620 798C690 819 735 810 772 784C808 757 824 730 838 690V848H0Z"
              fill="#f0b545"
            />
            <path
              d="M0 658C130 662 240 680 340 710C440 742 530 786 620 812C700 834 750 822 790 794C804 784 812 774 820 764V848H0Z"
              fill="#07587f"
            />
          </g>
          <path d="M925 0C880 24 842 62 842 125L848 190L880 60Z" fill="#d9a444" />
          <path d="M985 0H916C880 26 850 66 850 130L852 190L985 20Z" fill="#07587f" />
          <path d="M985 0C905 26 850 82 848 200L853 210L985 6Z" fill="#f0b545" />
          <path
            d="M985 -2C915 26 855 88 852 178C850 270 862 360 862 450C862 640 836 750 748 850H985Z"
            fill="#f6f8fc"
          />
        </svg>
        <div className="photo-m">
          <img src={campusUrl} alt="Fresque d’Amadou Mahtar Mbow sur le campus de l’université" />
          <svg viewBox="0 0 400 66" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 14C110 4 190 62 400 34V66H0Z" fill="#f0b545" />
            <path d="M0 22C110 12 190 68 400 40V66H0Z" fill="#07587f" />
            <path d="M0 48C130 40 240 74 400 52V67H0Z" fill="#f6f8fc" />
          </svg>
        </div>
      </div>
      <div className="hero">
        <p>Université Amadou Mahtar Mbow</p>
        <i className="bar" />
        <h2>
          Transmettre le savoir,
          <br />
          Construire <em>l’avenir</em>
        </h2>
      </div>
      <ul className="values">
        <li>
          <svg>
            <use href="#cx-cap" />
          </svg>
          Excellence
        </li>
        <li>
          <svg>
            <use href="#cx-people" />
          </svg>
          Savoir
        </li>
        <li>
          <svg>
            <use href="#cx-torch" />
          </svg>
          Engagement
        </li>
      </ul>
    </>
  );
}

/* Motif et silhouette du campus, derrière la carte */
function Decor() {
  return (
    <>
      <svg className="motif" viewBox="0 0 230 848" preserveAspectRatio="xMaxYMin slice" aria-hidden="true">
        <defs>
          <pattern id="cx-bg" width="96" height="96" patternUnits="userSpaceOnUse">
            <path
              d="M48 4 92 48 48 92 4 48ZM48 22 74 48 48 74 22 48ZM48 40l8 8-8 8-8-8ZM0 22 22 0M74 0l22 22M0 74l22 22M74 96l22-22"
              fill="none"
              stroke="#d3deea"
              strokeWidth="7"
            />
          </pattern>
          <linearGradient id="cx-fd">
            <stop offset=".25" stopColor="#000" />
            <stop offset="1" stopColor="#fff" />
          </linearGradient>
          <mask id="cx-mk">
            <rect width="230" height="848" fill="url(#cx-fd)" />
          </mask>
        </defs>
        <rect width="230" height="848" fill="url(#cx-bg)" mask="url(#cx-mk)" opacity=".75" />
      </svg>
      <svg className="campus" viewBox="0 0 320 80" aria-hidden="true">
        <g fill="#c6d5e4">
          <path d="M70 80V52h34v-8h52v8h36v28zM118 44l12-12 12 12zM214 80V40h20V80zM280 80V4h40v76z" />
          <circle cx="22" cy="60" r="20" />
          <circle cx="44" cy="66" r="16" />
          <circle cx="252" cy="50" r="24" />
          <circle cx="236" cy="64" r="17" />
          <circle cx="270" cy="66" r="16" />
          <path d="M0 74h320v6H0z" />
        </g>
        <g fill="#f6f8fc">
          <path d="M78 58h5v8h-5zM90 58h5v8h-5zM110 52h5v9h-5zM124 52h5v9h-5zM138 52h5v9h-5zM164 58h5v8h-5zM177 58h5v8h-5zM286 12h6v9h-6zM298 12h6v9h-6zM310 12h6v9h-6zM286 30h6v9h-6zM298 30h6v9h-6zM310 30h6v9h-6zM286 48h6v9h-6zM298 48h6v9h-6zM310 48h6v9h-6z" />
        </g>
      </svg>
    </>
  );
}

export default function LoginPage({ onSuccess }) {
  const { login } = useAuth();

  const [email, setEmail] = useState('');
  const [motDePasse, setMotDePasse] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [infoMessage, setInfoMessage] = useState('');

  async function handleSubmit(e) {
    e.preventDefault();
    setErrorMessage('');
    setInfoMessage('');
    setSubmitting(true);

    try {
      const authenticatedUser = await login({
        email: email.trim(),
        motDePasse,
      });

      if (onSuccess) {
        onSuccess(authenticatedUser);
      }
    } catch (err) {
      if (!err.status || err.status >= 500) {
        // Serveur injoignable ou erreur interne : jamais de détail technique à l'écran.
        setErrorMessage('Service momentanément indisponible. Réessayez plus tard.');
      } else if (err.errors) {
        const firstError = Object.values(err.errors).flat()[0];
        setErrorMessage(firstError || err.message);
      } else if (err.status === 401) {
        setErrorMessage('Email ou mot de passe incorrect.');
      } else if (err.status === 403) {
        setErrorMessage("Ce compte est désactivé. Contactez l'administration.");
      } else {
        setErrorMessage(err.message || 'Impossible de se connecter.');
      }
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <main className="connexion">
      <Icones />
      <Scene />
      <section className="side">
        <Decor />
        <div className="brand">
          <div className="logo" role="img" aria-label="KRONOS">
            KR
            <svg viewBox="0 0 48 48">
              <circle cx="24" cy="24" r="20.6" fill="#fff" stroke="#f0b545" strokeWidth="6" />
              <path
                d="M24 12.500v11.500l7.5 5"
                fill="none"
                stroke="#f0b545"
                strokeWidth="3.6"
                strokeLinecap="round"
                strokeLinejoin="round"
              />
            </svg>
            NOS
          </div>
          <p className="univ">Université Amadou Mahtar Mbow</p>
          <p className="tag">PLATEFORME DE GESTION UNIVERSITAIRE</p>
          <i className="sep" />
        </div>
        <div className="card">
          <svg className="cap" aria-hidden="true">
            <use href="#cx-cap" />
          </svg>
          <h1>
            Bienvenue sur <b>KRONOS</b>
          </h1>
          <p className="sub">Connectez-vous pour accéder à votre espace</p>
          {errorMessage && (
            <div className="msg err" role="alert">
              {errorMessage}
            </div>
          )}
          {infoMessage && (
            <div className="msg info" role="status">
              {infoMessage}
            </div>
          )}
          <form onSubmit={handleSubmit}>
            <div className="field">
              <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.2"
                strokeLinejoin="round"
              >
                <circle cx="12" cy="7.5" r="4.2" />
                <path d="M3.8 21c0-4.4 3.4-6.6 8.2-6.600s8.2 2.2 8.2 6.600z" />
              </svg>
              <input
                id="email"
                name="email"
                type="email"
                autoComplete="username"
                placeholder="Adresse e-mail"
                aria-label="Adresse e-mail"
                required
                value={email}
                onChange={(e) => setEmail(e.target.value)}
              />
            </div>
            <div className="field">
              <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.2"
                strokeLinejoin="round"
              >
                <rect x="4" y="10" width="16" height="11.5" rx="2.5" />
                <path d="M7.5 10V7a4.5 4.5 0 0 1 9 0v3" />
                <path d="M12 14.500v2.5" strokeLinecap="round" />
              </svg>
              <input
                id="mot_de_passe"
                name="mot_de_passe"
                type={showPassword ? 'text' : 'password'}
                autoComplete="current-password"
                placeholder="Mot de passe"
                aria-label="Mot de passe"
                required
                value={motDePasse}
                onChange={(e) => setMotDePasse(e.target.value)}
              />
              <button
                type="button"
                className="eye"
                onClick={() => setShowPassword((v) => !v)}
                aria-label={showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
              >
                <svg
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  strokeWidth="2"
                  strokeLinecap="round"
                >
                  <path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12z" />
                  <circle cx="12" cy="12" r="3" />
                  {!showPassword && <path d="M4 3.5l16 17" />}
                </svg>
              </button>
            </div>
            <button
              type="button"
              className="link"
              onClick={() => {
                setErrorMessage('');
                setInfoMessage(
                  "Pour réinitialiser votre mot de passe, contactez l'administrateur de la plateforme.",
                );
              }}
            >
              Mot de passe oublié ?
            </button>
            <button type="submit" className="go" disabled={submitting}>
              {submitting ? (
                <i className="spin" />
              ) : (
                <svg
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  strokeWidth="2.2"
                  strokeLinecap="round"
                  strokeLinejoin="round"
                >
                  <path d="M9 7V4.500A1.5 1.5 0 0 1 10.5 3h8A1.5 1.5 0 0 1 20 4.500v15a1.5 1.5 0 0 1-1.5 1.500h-8A1.5 1.5 0 0 1 9 19.500V17M3 12h11M10.5 8.5 14 12l-3.5 3.5" />
                </svg>
              )}
              <span>{submitting ? 'Connexion...' : 'Se connecter'}</span>
            </button>
          </form>
          {ACCES_INSTITUTIONNEL && (
            <>
              <div className="or">ou</div>
              <button type="button" className="inst">
                <svg aria-hidden="true">
                  <use href="#cx-people" />
                </svg>
                <span>Accès institutionnel</span>
              </button>
            </>
          )}
        </div>
      </section>
    </main>
  );
}