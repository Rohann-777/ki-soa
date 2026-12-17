import { DatePipe, DecimalPipe } from '@angular/common';
import { HttpClient, httpResource } from '@angular/common/http';
import { Component, computed, effect, inject, signal } from '@angular/core';
import { FormControl, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTooltipModule } from '@angular/material/tooltip';
import { RouterLink } from '@angular/router';
import { AuthService } from '../../core/auth/auth-service';
import { GaugeTone, RingGauge } from '../../shared/charts/ring-gauge';
import { Farm, ForecastStatus, StockForecast } from '../../core/models';
import { Notifier } from '../../core/notifier';

const TONES: Record<ForecastStatus, GaugeTone> = {
  order_now: 'danger',
  order_soon: 'warning',
  ok: 'ok',
  no_consumption: 'neutral',
};

const STATUS_LABELS: Record<ForecastStatus, string> = {
  order_now: 'Commander maintenant',
  order_soon: 'Commander bientôt',
  ok: 'Stock suffisant',
  no_consumption: 'Pas de consommation prévue',
};

/**
 * MODULE PERSONNEL — prévision de rupture d'aliment.
 * Les prévisions sont calculées en arrière-plan (Job) après chaque mouvement
 * et chaque matin ; cette page les lit, les plus urgentes d'abord.
 */
@Component({
  selector: 'app-forecasts-page',
  imports: [
    DatePipe,
    DecimalPipe,
    ReactiveFormsModule,
    RouterLink,
    MatButtonModule,
    MatCardModule,
    MatExpansionModule,
    MatFormFieldModule,
    MatIconModule,
    MatInputModule,
    MatProgressBarModule,
    MatTooltipModule,
    RingGauge,
  ],
  templateUrl: './forecasts-page.html',
  styleUrl: './forecasts-page.scss',
})
export class ForecastsPage {
  protected readonly auth = inject(AuthService);
  private readonly http = inject(HttpClient);
  private readonly notifier = inject(Notifier);

  protected readonly resource = httpResource<{ data: StockForecast[] }>(() => '/api/forecasts');
  protected readonly forecasts = computed(() => this.resource.value()?.data ?? []);
  protected readonly statusLabels = STATUS_LABELS;

  private readonly farmResource = httpResource<{ data: Farm }>(() => '/api/farm');
  protected readonly coverage = new FormControl<number | null>(null, [
    Validators.required,
    Validators.min(1),
    Validators.max(180),
  ]);
  protected readonly savingCoverage = signal(false);

  constructor() {
    // Pré-remplit la couverture cible dès que l'exploitation est chargée.
    effect(() => {
      const farm = this.farmResource.value()?.data;
      if (farm && this.coverage.pristine) {
        this.coverage.setValue(farm.target_coverage_days);
      }
    });
  }

  /** Part du délai de réapprovisionnement encore couverte par le stock (jauge). */
  /** Couleur de la jauge selon l'urgence (le libellé du statut l'accompagne toujours). */
  protected tone(f: StockForecast): GaugeTone {
    return TONES[f.status];
  }

  protected gauge(f: StockForecast): number {
    if (f.days_remaining === null) {
      return 100;
    }
    const target = Math.max(1, f.input.lead_time_days * 2);
    return Math.min(100, (Number(f.days_remaining) / target) * 100);
  }

  protected refresh(): void {
    this.http.post<{ message: string }>('/api/forecasts/refresh', {}).subscribe(({ message }) => {
      this.notifier.success(
        `${message} Le calcul s'exécute en arrière-plan (worker de file d'attente).`,
      );
      setTimeout(() => this.resource.reload(), 3000);
    });
  }

  protected saveCoverage(): void {
    if (this.coverage.invalid) {
      this.coverage.markAsTouched();
      return;
    }
    this.savingCoverage.set(true);
    this.http.patch('/api/farm', { target_coverage_days: this.coverage.value }).subscribe({
      next: () => {
        this.savingCoverage.set(false);
        this.coverage.markAsPristine();
        this.notifier.success(
          'Couverture cible enregistrée. Relancez le calcul pour mettre à jour les quantités suggérées.',
        );
      },
      error: () => this.savingCoverage.set(false),
    });
  }
}
