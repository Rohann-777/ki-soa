import { httpResource } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { MatTableModule } from '@angular/material/table';
import { Farm, Paginated } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { OptionsService } from '../../core/options-service';
import { cleanParams } from '../../shared/forms';
import { FarmFormDialog } from './farm-form-dialog';

/** Exploitations de la plateforme (locataires SaaS). Pas de suppression : suspension ou archivage. */
@Component({
  selector: 'app-admin-farms-page',
  imports: [
    MatButtonModule,
    MatCardModule,
    MatFormFieldModule,
    MatIconModule,
    MatProgressBarModule,
    MatSelectModule,
    MatTableModule,
  ],
  template: `
    <header class="page-header">
      <span class="page-icon"><mat-icon>agriculture</mat-icon></span>
      <div>
        <h1>Exploitations</h1>
        <p class="subtitle">Chaque exploitation ne voit que ses propres données</p>
      </div>
      <button mat-flat-button (click)="open(null)">
        <mat-icon>add</mat-icon> Nouvelle exploitation
      </button>
    </header>

    <mat-card appearance="outlined">
      <mat-card-content>
        <div class="filters">
          <mat-form-field subscriptSizing="dynamic">
            <mat-label>Statut</mat-label>
            <mat-select [value]="status()" (valueChange)="status.set($event)">
              <mat-option value="">Tous</mat-option>
              @for (s of options.list('farm_statuses'); track s.value) {
                <mat-option [value]="s.value">{{ s.label }}</mat-option>
              }
            </mat-select>
          </mat-form-field>
        </div>
      </mat-card-content>
      @if (resource.isLoading()) {
        <mat-progress-bar mode="indeterminate" />
      }
      <div class="table-wrapper">
        <table mat-table [dataSource]="farms()" class="full">
          <ng-container matColumnDef="name">
            <th mat-header-cell *matHeaderCellDef>Exploitation</th>
            <td mat-cell *matCellDef="let f">
              <strong>{{ f.name }}</strong><br /><span class="muted">{{ f.location }}</span>
            </td>
          </ng-container>
          <ng-container matColumnDef="type">
            <th mat-header-cell *matHeaderCellDef>Type</th>
            <td mat-cell *matCellDef="let f">{{ f.type.label }}</td>
          </ng-container>
          <ng-container matColumnDef="capacity">
            <th mat-header-cell *matHeaderCellDef class="num">Capacité</th>
            <td mat-cell *matCellDef="let f" class="num">{{ f.capacity }}</td>
          </ng-container>
          <ng-container matColumnDef="manager">
            <th mat-header-cell *matHeaderCellDef>Responsable</th>
            <td mat-cell *matCellDef="let f">{{ f.manager?.name ?? '—' }}</td>
          </ng-container>
          <ng-container matColumnDef="users">
            <th mat-header-cell *matHeaderCellDef class="num">Comptes</th>
            <td mat-cell *matCellDef="let f" class="num">{{ f.users_count }}</td>
          </ng-container>
          <ng-container matColumnDef="status">
            <th mat-header-cell *matHeaderCellDef>Statut</th>
            <td mat-cell *matCellDef="let f">
              <span
                class="tag"
                [class.active]="f.status.value === 'active'"
                [class.cancelled]="f.status.value === 'suspended'"
                >{{ f.status.label }}</span
              >
            </td>
          </ng-container>
          <ng-container matColumnDef="actions">
            <th mat-header-cell *matHeaderCellDef></th>
            <td mat-cell *matCellDef="let f" class="num">
              <button mat-icon-button (click)="open(f)" aria-label="Modifier">
                <mat-icon>edit</mat-icon>
              </button>
            </td>
          </ng-container>
          <tr mat-header-row *matHeaderRowDef="columns"></tr>
          <tr mat-row *matRowDef="let row; columns: columns"></tr>
        </table>
      </div>
    </mat-card>
  `,
})
export class AdminFarmsPage {
  private readonly dialog = inject(MatDialog);
  private readonly notifier = inject(Notifier);
  protected readonly options = inject(OptionsService);

  protected readonly status = signal('');
  protected readonly resource = httpResource<Paginated<Farm>>(() => ({
    url: '/api/admin/farms',
    params: cleanParams({ status: this.status() }),
  }));
  protected readonly farms = computed(() => this.resource.value()?.data ?? []);
  protected readonly columns = [
    'name',
    'type',
    'capacity',
    'manager',
    'users',
    'status',
    'actions',
  ];

  protected open(farm: Farm | null): void {
    this.dialog
      .open(FarmFormDialog, { data: farm, width: '640px' })
      .afterClosed()
      .subscribe((saved?: Farm) => {
        if (saved) {
          this.notifier.success(`Exploitation « ${saved.name} » enregistrée.`);
          this.resource.reload();
        }
      });
  }
}
