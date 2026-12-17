import { HttpClient, HttpErrorResponse, httpResource } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { Farm, Paginated, User } from '../../core/models';
import { OptionsService } from '../../core/options-service';
import { applyServerErrors, errorMessage, OUTLINE_FIELDS } from '../../shared/forms';

@Component({
  selector: 'app-farm-form-dialog',
  providers: [OUTLINE_FIELDS],
  imports: [
    ReactiveFormsModule,
    MatButtonModule,
    MatDialogModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
  ],
  template: `
    <h2 mat-dialog-title>{{ farm ? farm.name : 'Nouvelle exploitation' }}</h2>
    <mat-dialog-content>
      <form [formGroup]="form" class="dialog-form" id="farm-form" (ngSubmit)="submit()">
        <mat-form-field class="full-width">
          <mat-label>Nom</mat-label>
          <input matInput formControlName="name" />
          <mat-error>{{ errorMessage(form.controls.name) }}</mat-error>
        </mat-form-field>
        <mat-form-field class="full-width">
          <mat-label>Localisation</mat-label>
          <input matInput formControlName="location" />
          <mat-error>{{ errorMessage(form.controls.location) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Type</mat-label>
          <mat-select formControlName="type">
            @for (t of options.list('farm_types'); track t.value) {
              <mat-option [value]="t.value">{{ t.label }}</mat-option>
            }
          </mat-select>
          <mat-error>{{ errorMessage(form.controls.type) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Capacité</mat-label>
          <input matInput type="number" min="1" formControlName="capacity" />
          <span matTextSuffix>places</span>
          <mat-error>{{ errorMessage(form.controls.capacity) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Statut</mat-label>
          <mat-select formControlName="status">
            @for (s of options.list('farm_statuses'); track s.value) {
              <mat-option [value]="s.value">{{ s.label }}</mat-option>
            }
          </mat-select>
          <mat-hint>Une exploitation suspendue ne peut plus se connecter.</mat-hint>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Couverture cible du stock</mat-label>
          <input matInput type="number" min="1" formControlName="target_coverage_days" />
          <span matTextSuffix>jours</span>
        </mat-form-field>
        @if (farm) {
          <mat-form-field class="full-width">
            <mat-label>Responsable d'exploitation</mat-label>
            <mat-select formControlName="manager_id">
              <mat-option [value]="null">Aucun</mat-option>
              @for (m of managers(); track m.id) {
                <mat-option [value]="m.id">{{ m.name }} — {{ m.email }}</mat-option>
              }
            </mat-select>
            <mat-hint
              >Seuls les comptes responsables actifs de cette exploitation sont proposés.</mat-hint
            >
            <mat-error>{{ errorMessage(form.controls.manager_id) }}</mat-error>
          </mat-form-field>
        }
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Annuler</button>
      <button mat-flat-button type="submit" form="farm-form" [disabled]="saving()">
        Enregistrer
      </button>
    </mat-dialog-actions>
  `,
})
export class FarmFormDialog {
  private readonly http = inject(HttpClient);
  private readonly dialogRef = inject(MatDialogRef<FarmFormDialog, Farm>);
  protected readonly farm = inject<Farm | null>(MAT_DIALOG_DATA);
  protected readonly options = inject(OptionsService);
  protected readonly errorMessage = errorMessage;
  protected readonly saving = signal(false);

  private readonly managersResource = httpResource<Paginated<User>>(() =>
    this.farm
      ? { url: '/api/admin/users', params: { farm_id: this.farm.id, role: 'manager', active: 1 } }
      : undefined,
  );
  protected readonly managers = computed(() => this.managersResource.value()?.data ?? []);

  protected readonly form = inject(FormBuilder).group({
    name: [this.farm?.name ?? '', [Validators.required, Validators.maxLength(120)]],
    location: [this.farm?.location ?? '', [Validators.required, Validators.maxLength(160)]],
    type: [this.farm?.type.value ?? 'finish', Validators.required],
    capacity: [
      this.farm?.capacity ?? (null as number | null),
      [Validators.required, Validators.min(1)],
    ],
    status: [this.farm?.status.value ?? 'active'],
    target_coverage_days: [
      this.farm?.target_coverage_days ?? 30,
      [Validators.min(1), Validators.max(180)],
    ],
    manager_id: [this.farm?.manager?.id ?? (null as number | null)],
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const { manager_id, ...value } = this.form.getRawValue();
    const request = this.farm
      ? this.http.patch<{ data: Farm }>(`/api/admin/farms/${this.farm.id}`, {
          ...value,
          manager_id,
        })
      : this.http.post<{ data: Farm }>('/api/admin/farms', value);

    this.saving.set(true);
    request.subscribe({
      next: ({ data }) => this.dialogRef.close(data),
      error: (e: HttpErrorResponse) => {
        this.saving.set(false);
        applyServerErrors(this.form, e);
      },
    });
  }
}
