import { gazeFromText, LoginFormState, resolvePigMood } from './pig-mood';

const state = (overrides: Partial<LoginFormState>): LoginFormState => ({
  focus: null,
  passwordHidden: true,
  outcome: 'none',
  ...overrides,
});

describe('resolvePigMood', () => {
  it('reste au repos sans champ actif', () => {
    expect(resolvePigMood(state({}))).toBe('idle');
  });

  it("suit l'e-mail des yeux", () => {
    expect(resolvePigMood(state({ focus: 'email' }))).toBe('watching');
  });

  it('se cache les yeux pendant la saisie du mot de passe', () => {
    expect(resolvePigMood(state({ focus: 'password' }))).toBe('hiding');
  });

  it('jette un œil si le mot de passe est affiché en clair', () => {
    expect(resolvePigMood(state({ focus: 'password', passwordHidden: false }))).toBe('peeking');
  });

  it('est triste après un mot de passe refusé, même champ actif', () => {
    expect(resolvePigMood(state({ focus: 'password', outcome: 'failed' }))).toBe('sad');
  });

  it('exprime sa joie après une connexion réussie', () => {
    expect(resolvePigMood(state({ focus: 'password', outcome: 'succeeded' }))).toBe('happy');
  });
});

describe('gazeFromText', () => {
  it('regarde à gauche quand le champ est vide', () => {
    expect(gazeFromText('')).toBe(-1);
  });

  it('regarde au centre à mi-longueur', () => {
    expect(gazeFromText('a'.repeat(14))).toBe(0);
  });

  it('ne dépasse pas la droite pour un texte long', () => {
    expect(gazeFromText('a'.repeat(80))).toBe(1);
  });
});
