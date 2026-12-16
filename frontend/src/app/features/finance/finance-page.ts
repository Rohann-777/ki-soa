import { httpResource } from '@angular/common/http';
import { Component, computed, signal } from '@angular/core';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTableModule } from '@angular/material/table';
import { MatTabsModule } from '@angular/material/tabs';
import { RouterLink } from '@angular/router';
import { BatchPerformance, FinanceSummary } from '../../core/models';
import { AriaryPipe } from '../../shared/ariary-pipe';
import { toApiDate } from '../../shared/forms';
import { FinanceEntries } from './finance-entries';

/**
 * Gestion financière simplifiée (responsable uniquement, Gate "view-finances").
 *   Marge simplifiée = Recettes − Dépenses
 */
@Component({
  selector: 'app-finance-page',
  imports: [
    AriaryPipe,
    RouterLink,
    MatCardModule,
    MatFormFieldModule,
    MatIconModule,
    MatInputModule,
    MatProgressBarModule,
    MatTableModule,
    MatTabsModule,
    FinanceEntries,
  ],
  templateUrl: './finance-page.html',
  styleUrl: './finance-page.scss',
})
export class FinancePage {
  protected readonly from = signal(toApiDate(new Date(new Date().getFullYear(), 0, 1))!);
  protected readonly to = signal(toApiDate(new Date())!);

  protected readonly summaryResource = httpResource<{ data: FinanceSummary }>(() => ({
    url: '/api/finance/summary',
    params: { from: this.from(), to: this.to() },
  }));
  protected readonly summary = computed(() => this.summaryResource.value()?.data);

  /** Classement des campagnes terminées : "lesquelles ont les meilleurs résultats ?" */
  private readonly rankingResource = httpResource<{ data: BatchPerformance[] }>(
    () => '/api/batches/performance',
  );
  protected readonly ranking = computed(() => this.rankingResource.value()?.data ?? []);
  protected readonly rankingColumns = [
    'rank',
    'code',
    'duration',
    'mortality',
    'fcr',
    'revenue',
    'cost',
    'margin',
    'per_head',
  ];

  /** Part de chaque catégorie dans le total (barres horizontales). */
  protected share(total: string, part: string): number {
    return Number(total) > 0 ? (Number(part) / Number(total)) * 100 : 0;
  }

  protected isNegative(value: string | null | undefined): boolean {
    return Number(value) < 0;
  }
}
