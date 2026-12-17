import { DatePipe } from '@angular/common';
import { HttpClient, HttpErrorResponse, httpResource } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTableModule } from '@angular/material/table';
import { MatTabsModule } from '@angular/material/tabs';
import { MatTooltipModule } from '@angular/material/tooltip';
import { AuthService } from '../../core/auth/auth-service';
import { Building, Paginated, Production } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { confirmAction } from '../../shared/confirm-dialog';
import { applyServerErrors, errorMessage } from '../../shared/forms';
import { BuildingFormDialog } from './building-form-dialog';

/** Unités de production (bâtiments) et types de production de l'exploitation. */
@Component({
  selector: 'app-buildings-page',
  imports: [
    DatePipe,
    ReactiveFormsModule,
    MatButtonModule,
    MatCardModule,
    MatFormFieldModule,
    MatIconModule,
    MatInputModule,
    MatProgressBarModule,
    MatTableModule,
    MatTabsModule,
    MatTooltipModule,
  ],
  template: `
    <header class="page-header">
      <span class="page-icon"><mat-icon>warehouse</mat-icon></span>
      <div>
        <h1>Bâtiments et productions</h1>
        <p class="subtitle">Unités de production de l'exploitation</p>
      </div>
      @if (auth.isManager()) {
        <button mat-flat-button (click)="openBuilding(null)">
          <mat-icon>add</mat-icon> Nouveau bâtiment
        </button>
      }
    </header>

    <mat-tab-group animationDuration="0ms">
      <mat-tab label="Bâtiments">
        @if (buildingsResource.isLoading()) {
          <mat-progress-bar mode="indeterminate" />
        }
        <div class="table-wrapper">
          <table mat-table [dataSource]="buildings()" class="full">
            <ng-container matColumnDef="code">
              <th mat-header-cell *matHeaderCellDef>Code</th>
              <td mat-cell *matCellDef="let b">
                <strong>{{ b.code }}</strong>
              </td>
            </ng-container>
            <ng-container matColumnDef="name">
              <th mat-header-cell *matHeaderCellDef>Nom</th>
              <td mat-cell *matCellDef="let b">
                {{ b.name }}<br /><span class="muted">{{ b.location }}</span>
              </td>
            </ng-container>
            <ng-container matColumnDef="type">
              <th mat-header-cell *matHeaderCellDef>Type</th>
              <td mat-cell *matCellDef="let b">{{ b.type.label }}</td>
            </ng-container>
            <ng-container matColumnDef="capacity">
              <th mat-header-cell *matHeaderCellDef class="num">Capacité</th>
              <td mat-cell *matCellDef="let b" class="num">{{ b.capacity }} places</td>
            </ng-container>
            <ng-container matColumnDef="batches">
              <th mat-header-cell *matHeaderCellDef class="num">Lots en cours</th>
              <td mat-cell *matCellDef="let b" class="num">{{ b.active_batches_count }}</td>
            </ng-container>
            <ng-container matColumnDef="state">
              <th mat-header-cell *matHeaderCellDef>État</th>
              <td mat-cell *matCellDef="let b">
                <span
                  class="tag"
                  [class.active]="b.state.value === 'operational'"
                  [class.planned]="b.state.value === 'maintenance'"
                  [class.cancelled]="b.state.value === 'out_of_service'"
                >
                  {{ b.state.label }}
                </span>
              </td>
            </ng-container>
            <ng-container matColumnDef="commissioned_on">
              <th mat-header-cell *matHeaderCellDef>Mise en service</th>
              <td mat-cell *matCellDef="let b">{{ b.commissioned_on | date: 'MM/yyyy' }}</td>
            </ng-container>
            <ng-container matColumnDef="actions">
              <th mat-header-cell *matHeaderCellDef></th>
              <td mat-cell *matCellDef="let b" class="num">
                @if (b.can.update) {
                  <button mat-icon-button matTooltip="Modifier" (click)="openBuilding(b)">
                    <mat-icon>edit</mat-icon>
                  </button>
                }
                @if (b.can.delete) {
                  <button mat-icon-button matTooltip="Supprimer" (click)="removeBuilding(b)">
                    <mat-icon>delete</mat-icon>
                  </button>
                }
              </td>
            </ng-container>
            <tr mat-header-row *matHeaderRowDef="buildingColumns"></tr>
            <tr mat-row *matRowDef="let row; columns: buildingColumns"></tr>
          </table>
        </div>
      </mat-tab>

      <mat-tab label="Productions">
        <div class="table-wrapper">
          <table mat-table [dataSource]="productions()" class="full">
            <ng-container matColumnDef="name">
              <th mat-header-cell *matHeaderCellDef>Production</th>
              <td mat-cell *matCellDef="let p">
                <strong>{{ p.name }}</strong>
              </td>
            </ng-container>
            <ng-container matColumnDef="unit">
              <th mat-header-cell *matHeaderCellDef>Unité</th>
              <td mat-cell *matCellDef="let p">{{ p.unit }}</td>
            </ng-container>
            <ng-container matColumnDef="description">
              <th mat-header-cell *matHeaderCellDef>Description</th>
              <td mat-cell *matCellDef="let p" class="muted">{{ p.description }}</td>
            </ng-container>
            <ng-container matColumnDef="batches_count">
              <th mat-header-cell *matHeaderCellDef class="num">Lots</th>
              <td mat-cell *matCellDef="let p" class="num">{{ p.batches_count }}</td>
            </ng-container>
            <tr mat-header-row *matHeaderRowDef="productionColumns"></tr>
            <tr mat-row *matRowDef="let row; columns: productionColumns"></tr>
          </table>
        </div>

        @if (auth.isManager()) {
          <form
            [formGroup]="productionForm"
            (ngSubmit)="addProduction()"
            class="filters add-production"
          >
            <mat-form-field>
              <mat-label>Nouvelle production</mat-label>
              <input matInput formControlName="name" placeholder="Cochette de renouvellement" />
              <mat-error>{{ errorMessage(productionForm.controls.name) }}</mat-error>
            </mat-form-field>
            <mat-form-field>
              <mat-label>Unité</mat-label>
              <input matInput formControlName="unit" />
              <mat-error>{{ errorMessage(productionForm.controls.unit) }}</mat-error>
            </mat-form-field>
            <button mat-flat-button type="submit">Ajouter</button>
          </form>
        }
      </mat-tab>
    </mat-tab-group>
  `,
  styles: `
    .add-production {
      margin-top: 16px;
    }
  `,
})
export class BuildingsPage {
  protected readonly auth = inject(AuthService);
  private readonly http = inject(HttpClient);
  private readonly dialog = inject(MatDialog);
  private readonly notifier = inject(Notifier);
  protected readonly errorMessage = errorMessage;

  protected readonly buildingsResource = httpResource<Paginated<Building>>(() => ({
    url: '/api/buildings',
    params: { per_page: 100 },
  }));
  protected readonly buildings = computed(() => this.buildingsResource.value()?.data ?? []);
  private readonly productionsResource = httpResource<{ data: Production[] }>(
    () => '/api/productions',
  );
  protected readonly productions = computed(() => this.productionsResource.value()?.data ?? []);

  protected readonly buildingColumns = [
    'code',
    'name',
    'type',
    'capacity',
    'batches',
    'state',
    'commissioned_on',
    'actions',
  ];
  protected readonly productionColumns = ['name', 'unit', 'description', 'batches_count'];

  protected readonly productionForm = inject(FormBuilder).nonNullable.group({
    name: ['', [Validators.required, Validators.maxLength(120)]],
    unit: ['tête', Validators.required],
  });
  protected readonly saving = signal(false);

  protected openBuilding(building: Building | null): void {
    this.dialog
      .open(BuildingFormDialog, { data: building, width: '640px' })
      .afterClosed()
      .subscribe((saved?: Building) => {
        if (saved) {
          this.notifier.success(`Bâtiment ${saved.code} enregistré.`);
          this.buildingsResource.reload();
        }
      });
  }

  /** Refusé par l'API (409) si le bâtiment a hébergé des lots. */
  protected removeBuilding(building: Building): void {
    confirmAction(this.dialog, {
      title: 'Supprimer le bâtiment',
      message: `Supprimer ${building.code} — ${building.name} ? Un bâtiment ayant hébergé des lots ne peut pas être supprimé.`,
      confirm: 'Supprimer',
      danger: true,
    }).subscribe((ok) => {
      if (ok) {
        this.http.delete(`/api/buildings/${building.id}`).subscribe(() => {
          this.notifier.success('Bâtiment supprimé.');
          this.buildingsResource.reload();
        });
      }
    });
  }

  protected addProduction(): void {
    if (this.productionForm.invalid) {
      this.productionForm.markAllAsTouched();
      return;
    }
    this.http.post('/api/productions', this.productionForm.getRawValue()).subscribe({
      next: () => {
        this.notifier.success('Production ajoutée.');
        this.productionForm.reset({ name: '', unit: 'tête' });
        this.productionsResource.reload();
      },
      error: (e: HttpErrorResponse) => applyServerErrors(this.productionForm, e),
    });
  }
}
