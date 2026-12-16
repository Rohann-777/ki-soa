import { httpResource } from '@angular/common/http';
import { Component, computed } from '@angular/core';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';

interface Overview {
  farms: Record<'active' | 'suspended' | 'archived', number>;
  active_users: Record<'admin' | 'manager' | 'technician', number>;
  inactive_users: number;
}

/**
 * Vue d'ensemble de l'administrateur : supervision de la plateforme,
 * sans aucune donnée d'élevage ni donnée financière des exploitations.
 */
@Component({
  selector: 'app-admin-overview-page',
  imports: [MatCardModule, MatIconModule, MatProgressBarModule],
  template: `
    <header class="page-header">
      <div>
        <h1>Administration de la plateforme</h1>
        <p class="subtitle">Exploitations, comptes et rôles</p>
      </div>
    </header>

    @if (resource.isLoading()) {
      <mat-progress-bar mode="indeterminate" />
    }

    @if (overview(); as o) {
      <section class="cards">
        <mat-card appearance="outlined">
          <mat-card-header>
            <mat-icon mat-card-avatar>agriculture</mat-icon>
            <mat-card-title>Exploitations</mat-card-title>
          </mat-card-header>
          <mat-card-content>
            <p>
              <strong>{{ o.farms.active }}</strong> active(s)
            </p>
            <p>
              <strong>{{ o.farms.suspended }}</strong> suspendue(s)
            </p>
            <p>
              <strong>{{ o.farms.archived }}</strong> archivée(s)
            </p>
          </mat-card-content>
        </mat-card>
        <mat-card appearance="outlined">
          <mat-card-header>
            <mat-icon mat-card-avatar>group</mat-icon>
            <mat-card-title>Comptes actifs</mat-card-title>
          </mat-card-header>
          <mat-card-content>
            <p>
              <strong>{{ o.active_users.manager }}</strong> responsable(s) d'exploitation
            </p>
            <p>
              <strong>{{ o.active_users.technician }}</strong> technicien(s)
            </p>
            <p>
              <strong>{{ o.active_users.admin }}</strong> administrateur(s)
            </p>
            <p class="muted">{{ o.inactive_users }} compte(s) désactivé(s)</p>
          </mat-card-content>
        </mat-card>
      </section>
    }
  `,
  styles: `
    .cards {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 16px;
    }
    mat-icon[mat-card-avatar] {
      display: grid;
      place-items: center;
      background: var(--mat-sys-primary-container);
      color: var(--mat-sys-on-primary-container);
    }
    .muted {
      color: var(--mat-sys-on-surface-variant);
    }
  `,
})
export class AdminOverviewPage {
  protected readonly resource = httpResource<{ data: Overview }>(() => '/api/admin/overview');
  protected readonly overview = computed(() => this.resource.value()?.data);
}
