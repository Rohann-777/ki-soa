/** Humeur du cochon de la page de connexion : chaque valeur correspond à une pose du SVG. */
export type PigMood = 'idle' | 'watching' | 'hiding' | 'peeking' | 'sad' | 'happy';

/** Résultat de la dernière tentative de connexion. */
export type LoginOutcome = 'none' | 'failed' | 'succeeded';

export interface LoginFormState {
  /** Champ qui a le focus. */
  focus: 'email' | 'password' | null;
  /** Mot de passe masqué (champ de type "password"). */
  passwordHidden: boolean;
  /** Résultat de la dernière tentative ; effacé dès que l'utilisateur retape. */
  outcome: LoginOutcome;
}

/**
 * Choisit la pose du cochon d'après l'état du formulaire.
 *
 * Le résultat d'une tentative l'emporte : joie si le mot de passe est bon,
 * tristesse sinon. Sans résultat, le cochon réagit au champ actif : il suit
 * l'e-mail des yeux, se cache les yeux pendant la saisie du mot de passe, et
 * glisse un œil entre ses pattes si le mot de passe est affiché en clair.
 */
export function resolvePigMood(state: LoginFormState): PigMood {
  if (state.outcome === 'succeeded') {
    return 'happy';
  }

  if (state.outcome === 'failed') {
    return 'sad';
  }

  if (state.focus === 'password') {
    return state.passwordHidden ? 'hiding' : 'peeking';
  }

  return state.focus === 'email' ? 'watching' : 'idle';
}

/**
 * Direction du regard, de −1 (début du champ, à gauche) à +1 (à droite),
 * proportionnelle à la longueur du texte saisi : le cochon suit le curseur.
 */
export function gazeFromText(text: string, maxLength = 28): number {
  const ratio = Math.min(text.length, maxLength) / maxLength;

  return Math.round((ratio * 2 - 1) * 100) / 100;
}
