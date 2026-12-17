import { httpResource } from '@angular/common/http';
import { Component, computed } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { RouterLink } from '@angular/router';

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
  imports: [MatButtonModule, MatIconModule, MatProgressBarModule, RouterLink],
  template: `
    <header class="page-header">
      <span class="page-icon"><mat-icon>admin_panel_settings</mat-icon></span>
      <div>
        <h1>Administration de la plateforme</h1>
        <p class="subtitle">Exploitations, comptes et rôles — sans accès aux données d'élevage</p>
      </div>
    </header>

    @if (resource.isLoading()) {
      <mat-progress-bar mode="indeterminate" />
    }

    @if (overview(); as o) {
      <section class="grid">
        <article class="panel">
          <header class="panel-header">
            <div>
              <h2>Exploitations</h2>
              <p>{{ o.farms.active + o.farms.suspended + o.farms.archived }} au total</p>
            </div>
            <a mat-button routerLink="/admin/farms">
              Gérer
              <mat-icon iconPositionEnd>arrow_forward</mat-icon>
            </a>
          </header>
          <div class="tiles">
            <div class="tile ok">
              <mat-icon>check_circle</mat-icon>
              <strong>{{ o.farms.active }}</strong>
              <span>active(s)</span>
            </div>
            <div class="tile warning">
              <mat-icon>pause_circle</mat-icon>
              <strong>{{ o.farms.suspended }}</strong>
              <span>suspendue(s)</span>
            </div>
            <div class="tile neutral">
              <mat-icon>inventory</mat-icon>
              <strong>{{ o.farms.archived }}</strong>
              <span>archivée(s)</span>
            </div>
          </div>
        </article>

        <article class="panel">
          <header class="panel-header">
            <div>
              <h2>Comptes actifs</h2>
              <p>{{ o.inactive_users }} compte(s) désactivé(s)</p>
            </div>
            <a mat-button routerLink="/admin/users">
              Gérer
              <mat-icon iconPositionEnd>arrow_forward</mat-icon>
            </a>
          </header>
          <div class="tiles">
            <div class="tile brand">
              <mat-icon>supervisor_account</mat-icon>
              <strong>{{ o.active_users.manager }}</strong>
              <span>responsable(s)</span>
            </div>
            <div class="tile brand">
              <mat-icon>engineering</mat-icon>
              <strong>{{ o.active_users.technician }}</strong>
              <span>technicien(s)</span>
            </div>
            <div class="tile brand">
              <mat-icon>shield_person</mat-icon>
              <strong>{{ o.active_users.admin }}</strong>
              <span>administrateur(s)</span>
            </div>
          </div>
        </article>
      </section>
    }
  `,
  styles: `
    .grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
      gap: 20px;
    }
    .tiles {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 12px;
    }
    .tile {
      display: flex;
      flex-direction: column;
      gap: 2px;
      padding: 16px;
      border-radius: var(--kisoa-radius);
      background: var(--kisoa-pink-50);
      color: var(--mat-sys-on-surface-variant);
      font-size: 13px;

      mat-icon {
        margin-bottom: 6px;
        color: var(--kisoa-pink-600);
      }
      strong {
        font-size: 28px;
        font-weight: 800;
        color: var(--kisoa-plum-900);
      }
    }
    .tile.ok {
      background: var(--kisoa-success-bg);
      mat-icon {
        color: var(--kisoa-success);
      }
    }
    .tile.warning {
      background: var(--kisoa-warning-bg);
      mat-icon {
        color: var(--kisoa-warning);
      }
    }
    .tile.neutral {
      background: var(--kisoa-neutral-bg);
      mat-icon {
        color: var(--kisoa-plum-500);
      }
    }
  `,
})
export class AdminOverviewPage {
  protected readonly resource = httpResource<{ data: Overview }>(() => '/api/admin/overview');
  protected readonly overview = computed(() => this.resource.value()?.data);
}
