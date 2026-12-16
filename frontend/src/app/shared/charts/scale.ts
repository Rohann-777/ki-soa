/**
 * Pas « rond » pour un axe : 1, 2, 2,5 ou 5 × 10^n, au moins égal à `raw`.
 * Exemple : 3 400 000 → 5 000 000 ; 1 200 → 2 000 ; 0,3 → 0,5.
 */
export function niceStep(raw: number): number {
  if (raw <= 0) {
    return 1;
  }

  const power = 10 ** Math.floor(Math.log10(raw));
  const fraction = raw / power;
  const nice =
    fraction <= 1 ? 1 : fraction <= 2 ? 2 : fraction <= 2.5 ? 2.5 : fraction <= 5 ? 5 : 10;

  return nice * power;
}

/** Graduations de 0 au plus petit multiple « rond » couvrant `max`, en `count` intervalles. */
export function niceTicks(max: number, count = 4): number[] {
  const step = niceStep(max / count);

  return Array.from({ length: count + 1 }, (_, i) => i * step);
}
