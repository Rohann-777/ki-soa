import { stockTone } from './stock-levels';

describe('stockTone', () => {
  it("suit l'API pour un stock critique", () => {
    expect(stockTone(80, 100, true)).toBe('danger');
  });

  it("signale un stock bas jusqu'à deux fois le seuil", () => {
    expect(stockTone(200, 100, false)).toBe('warning');
  });

  it('considère le stock suffisant au-delà', () => {
    expect(stockTone(201, 100, false)).toBe('ok');
  });

  it("ne signale rien pour un intrant sans seuil d'alerte", () => {
    expect(stockTone(0, 0, false)).toBe('ok');
  });
});
