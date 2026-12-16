import { DatePipe, DecimalPipe } from '@angular/common';
import { httpResource } from '@angular/common/http';
import { Component, computed } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatChipsModule } from '@angular/material/chips';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTableModule } from '@angular/material/table';
import { MatTooltipModule } from '@angular/material/tooltip';
import { Dashboard } from '../../core/models';
import { AriaryPipe } from '../../shared/ariary-pipe';

@Component({
  selector: 'app-dashboard-page',
  imports: [
    AriaryPipe,
    DatePipe,
    DecimalPipe,
    MatButtonModule,
    MatCardModule,
    MatChipsModule,
    MatIconModule,
    MatProgressBarModule,
    MatTableModule,
    MatTooltipModule,
  ],
  templateUrl: './dashboard-page.html',
  styleUrl: './dashboard-page.scss',
})
export class DashboardPage {
  /** Données calculées et mises en cache par l'API (GET /api/dashboard). */
  protected readonly resource = httpResource<{ data: Dashboard }>(() => '/api/dashboard');
  protected readonly dashboard = computed(() => this.resource.value()?.data);

  protected readonly stockColumns = ['name', 'category', 'quantity', 'threshold', 'status'];

  /** Barres du graphique mensuel, en % de la plus grande valeur. */
  protected readonly monthlyBars = computed(() => {
    const monthly = this.dashboard()?.finance?.monthly ?? [];
    const max = Math.max(1, ...monthly.flatMap((m) => [Number(m.revenues), Number(m.expenses)]));

    return monthly.map((m) => ({
      ...m,
      label: new Date(`${m.month}-01T00:00:00`).toLocaleDateString('fr-FR', {
        month: 'short',
        year: '2-digit',
      }),
      revenuesPct: (Number(m.revenues) / max) * 100,
      expensesPct: (Number(m.expenses) / max) * 100,
    }));
  });

  /** Respect des rations : correct entre 90 % et 110 % du besoin théorique. */
  protected complianceLevel(value: string | null): 'good' | 'warn' | 'none' {
    if (value === null) {
      return 'none';
    }
    const rate = Number(value);
    return rate >= 90 && rate <= 110 ? 'good' : 'warn';
  }

  protected isNegative(value: string): boolean {
    return Number(value) < 0;
  }
}
