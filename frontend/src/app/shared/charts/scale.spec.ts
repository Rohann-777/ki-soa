import { niceStep, niceTicks } from './scale';

describe('niceStep', () => {
  it('arrondit au pas rond supérieur', () => {
    expect(niceStep(3_400_000)).toBe(5_000_000);
    expect(niceStep(1_200)).toBe(2_000);
    expect(niceStep(2_100)).toBe(2_500);
    expect(niceStep(7)).toBe(10);
  });

  it('garde une valeur déjà ronde', () => {
    expect(niceStep(2_000)).toBe(2_000);
  });

  it('renvoie 1 pour une valeur nulle ou négative', () => {
    expect(niceStep(0)).toBe(1);
  });
});

describe('niceTicks', () => {
  it('couvre le maximum en quatre intervalles réguliers', () => {
    expect(niceTicks(31_500_000)).toEqual([0, 10_000_000, 20_000_000, 30_000_000, 40_000_000]);
  });
});
