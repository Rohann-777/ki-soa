import { DatePipe, DecimalPipe, formatNumber } from '@angular/common';
import { httpResource } from '@angular/common/http';
import { Component, computed, inject } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTooltipModule } from '@angular/material/tooltip';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth-service';
import { Dashboard } from '../../core/models';
import { AriaryPipe } from '../../shared/ariary-pipe';
import { MonthlyChart } from '../../shared/charts/monthly-chart';
import { GaugeTone, RingGauge } from '../../shared/charts/ring-gauge';
import { PigMascot } from '../../shared/pig-mascot/pig-mascot';
import { PigMood } from '../../shared/pig-mascot/pig-mood';
import { ActivityTimeline } from './activity-timeline';
import { StockLevels } from './stock-levels';

interface Gauge {
  key: string;
  percent: number | null;
  display: string;
  unit: string;
  label: string;
  help: string;
  tone: GaugeTone;
  status: { icon: string; text: string } | null;
}

/** Nombre au format français, ou tiret si l'indicateur n'est pas calculable. */
function fr(value: string | null, digits = '1.0-1'): string {
  return value === null ? '—' : formatNumber(Number(value), 'fr', digits);
}

@Component({
  selector: 'app-dashboard-page',
  imports: [
    AriaryPipe,
    DatePipe,
    DecimalPipe,
    RouterLink,
    MatButtonModule,
    MatIconModule,
    MatProgressBarModule,
    MatTooltipModule,
    ActivityTimeline,
    MonthlyChart,
    PigMascot,
    RingGauge,
    StockLevels,
  ],
  templateUrl: './dashboard-page.html',
  styleUrl: './dashboard-page.scss',
})
export class DashboardPage {
  private readonly auth = inject(AuthService);

  /** Données calculées et mises en cache par l'API (GET /api/dashboard). */
  protected readonly resource = httpResource<{ data: Dashboard }>(() => '/api/dashboard');
  protected readonly dashboard = computed(() => this.resource.value()?.data);

  protected readonly farmName = computed(() => this.auth.user()?.farm?.name ?? '');

  /** Le cochon s'inquiète tant qu'un stock est sous son seuil d'alerte. */
  protected readonly pigMood = computed<PigMood>(() =>
    this.dashboard()?.alerts.critical_stocks.length ? 'sad' : 'idle',
  );

  protected readonly gauges = computed<Gauge[]>(() => {
    const indicators = this.dashboard()?.indicators;

    if (!indicators) {
      return [];
    }

    const compliance = indicators.ration_compliance_7d;
    const rate = compliance === null ? null : Number(compliance);
    const inTarget = rate !== null && rate >= 90 && rate <= 110;

    return [
      {
        key: 'occupancy',
        percent: indicators.occupancy_rate === null ? null : Number(indicators.occupancy_rate),
        display: fr(indicators.occupancy_rate),
        unit: '%',
        label: "Taux d'occupation",
        help: 'Animaux présents / places des bâtiments en service',
        tone: 'brand',
        status: null,
      },
      {
        key: 'mortality',
        percent:
          indicators.mortality_rate_active_batches === null
            ? null
            : Number(indicators.mortality_rate_active_batches),
        display: fr(indicators.mortality_rate_active_batches),
        unit: '%',
        label: 'Mortalité (lots en cours)',
        help: 'Mortalités des lots en cours / effectif initial',
        tone: 'neutral',
        status: null,
      },
      {
        key: 'compliance',
        percent: rate === null ? null : Math.min(rate, 100),
        display: fr(compliance),
        unit: '%',
        label: 'Respect des rations (7 j)',
        help: 'Aliment distribué sur 7 jours / besoin théorique des rations (cible : 90 à 110 %)',
        tone: rate === null ? 'neutral' : inTarget ? 'ok' : 'warning',
        status:
          rate === null
            ? null
            : inTarget
              ? { icon: 'check_circle', text: 'Dans la cible' }
              : { icon: 'error', text: rate < 90 ? 'Sous la cible' : 'Au-dessus de la cible' },
      },
      {
        key: 'conversion',
        percent: null,
        display: fr(indicators.avg_feed_conversion_ratio, '1.2-2'),
        unit: 'kg / kg',
        label: 'IC moyen (lots terminés)',
        help: "Indice de consommation : kg d'aliment par kg de poids gagné",
        tone: 'neutral',
        status: null,
      },
    ];
  });

  protected isNegative(value: string): boolean {
    return Number(value) < 0;
  }
}
