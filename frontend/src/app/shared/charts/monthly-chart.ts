import { ChangeDetectionStrategy, Component, computed, input, signal } from '@angular/core';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { MatIconModule } from '@angular/material/icon';
import { MatTooltipModule } from '@angular/material/tooltip';
import { AriaryPipe } from '../ariary-pipe';
import { niceTicks } from './scale';

export interface MonthlyPoint {
  month: string; // AAAA-MM
  revenues: string;
  expenses: string;
  margin: string;
}

const compact = new Intl.NumberFormat('fr-FR', { notation: 'compact', maximumFractionDigits: 1 });
const full = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 });

function monthDate(month: string): Date {
  return new Date(`${month}-01T00:00:00`);
}

/**
 * Recettes et dépenses par mois : deux colonnes par mois sur un axe commun.
 * Légende toujours visible, infobulle par mois (zone de survol plus large que
 * les barres) et vue tableau pour lire les montants exacts.
 */
@Component({
  selector: 'app-monthly-chart',
  imports: [AriaryPipe, MatButtonToggleModule, MatIconModule, MatTooltipModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './monthly-chart.html',
  styleUrl: './monthly-chart.scss',
})
export class MonthlyChart {
  readonly months = input.required<MonthlyPoint[]>();

  protected readonly view = signal<'chart' | 'table'>('chart');

  protected readonly ticks = computed(() => {
    const values = this.months().flatMap((m) => [Number(m.revenues), Number(m.expenses)]);
    const ticks = niceTicks(Math.max(1, ...values));
    const top = ticks[ticks.length - 1];

    return ticks.map((value) => ({
      value,
      pct: (value / top) * 100,
      label: value === 0 ? '0' : compact.format(value),
    }));
  });

  protected readonly columns = computed(() => {
    const top = this.ticks()[this.ticks().length - 1].value;

    return this.months().map((m) => {
      const date = monthDate(m.month);
      const longLabel = date.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });

      return {
        key: m.month,
        label: date.toLocaleDateString('fr-FR', { month: 'short' }),
        longLabel,
        revenues: m.revenues,
        expenses: m.expenses,
        margin: m.margin,
        revenuesPct: (Number(m.revenues) / top) * 100,
        expensesPct: (Number(m.expenses) / top) * 100,
        tooltip:
          `${longLabel}\n` +
          `Recettes : ${full.format(Number(m.revenues))} Ar\n` +
          `Dépenses : ${full.format(Number(m.expenses))} Ar\n` +
          `Marge : ${full.format(Number(m.margin))} Ar`,
      };
    });
  });

  /** Résumé lu par les lecteurs d'écran à la place du graphique. */
  protected readonly summary = computed(() => {
    const last = this.columns().at(-1);

    return last
      ? `Recettes et dépenses des ${this.columns().length} derniers mois. ` +
          `En ${last.longLabel} : recettes ${full.format(Number(last.revenues))} ariary, ` +
          `dépenses ${full.format(Number(last.expenses))} ariary.`
      : 'Aucune donnée mensuelle.';
  });
}
