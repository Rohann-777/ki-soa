import { HttpErrorResponse, httpResource } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatDatepickerModule } from '@angular/material/datepicker';
import { MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { Batch, Building, Paginated, Production } from '../../core/models';
import { applyServerErrors, errorMessage, toApiDate, OUTLINE_FIELDS } from '../../shared/forms';
import { BatchesApi } from './batches-api';

/** Création d'un lot (campagne). */
@Component({
  selector: 'app-batch-form-dialog',
  providers: [OUTLINE_FIELDS],
  imports: [
    ReactiveFormsModule,
    MatButtonModule,
    MatDatepickerModule,
    MatDialogModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
  ],
  template: `
    <h2 mat-dialog-title>Nouveau lot</h2>
    <mat-dialog-content>
      @if (formError()) {
        <p class="form-error" role="alert">{{ formError() }}</p>
      }
      <form [formGroup]="form" class="dialog-form" id="batch-form" (ngSubmit)="submit()">
        <mat-form-field>
          <mat-label>Code du lot</mat-label>
          <input matInput formControlName="code" placeholder="LOT-2026-06" />
          <mat-error>{{ errorMessage(form.controls.code) }}</mat-error>
        </mat-form-field>

        <mat-form-field>
          <mat-label>Production</mat-label>
          <mat-select formControlName="production_id">
            @for (p of productions(); track p.id) {
              <mat-option [value]="p.id">{{ p.name }}</mat-option>
            }
          </mat-select>
          <mat-error>{{ errorMessage(form.controls.production_id) }}</mat-error>
        </mat-form-field>

        <mat-form-field class="full-width">
          <mat-label>Bâtiment</mat-label>
          <mat-select formControlName="building_id">
            @for (b of buildings(); track b.id) {
              <mat-option [value]="b.id"
                >{{ b.code }} — {{ b.name }} ({{ b.capacity }} places)</mat-option
              >
            }
          </mat-select>
          <mat-hint>Seuls les bâtiments en service sont proposés.</mat-hint>
          <mat-error>{{ errorMessage(form.controls.building_id) }}</mat-error>
        </mat-form-field>

        <mat-form-field>
          <mat-label>Date de début</mat-label>
          <input matInput [matDatepicker]="start" formControlName="started_on" />
          <mat-datepicker-toggle matIconSuffix [for]="start" />
          <mat-datepicker #start />
          <mat-error>{{ errorMessage(form.controls.started_on) }}</mat-error>
        </mat-form-field>

        <mat-form-field>
          <mat-label>Fin prévue</mat-label>
          <input matInput [matDatepicker]="end" formControlName="expected_end_on" />
          <mat-datepicker-toggle matIconSuffix [for]="end" />
          <mat-datepicker #end />
          <mat-error>{{ errorMessage(form.controls.expected_end_on) }}</mat-error>
        </mat-form-field>

        <mat-form-field>
          <mat-label>Effectif à l'entrée</mat-label>
          <input matInput type="number" min="1" formControlName="initial_headcount" />
          <span matTextSuffix>têtes</span>
          <mat-error>{{ errorMessage(form.controls.initial_headcount) }}</mat-error>
        </mat-form-field>

        <mat-form-field>
          <mat-label>Poids moyen à l'entrée</mat-label>
          <input matInput type="number" step="0.1" formControlName="initial_avg_weight_kg" />
          <span matTextSuffix>kg</span>
          <mat-error>{{ errorMessage(form.controls.initial_avg_weight_kg) }}</mat-error>
        </mat-form-field>

        <mat-form-field class="full-width">
          <mat-label>Statut initial</mat-label>
          <mat-select formControlName="status">
            <mat-option value="planned">Planifié (animaux pas encore arrivés)</mat-option>
            <mat-option value="active">En cours (animaux déjà présents)</mat-option>
          </mat-select>
        </mat-form-field>

        <mat-form-field class="full-width">
          <mat-label>Notes</mat-label>
          <textarea matInput rows="2" formControlName="notes"></textarea>
        </mat-form-field>
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Annuler</button>
      <button mat-flat-button type="submit" form="batch-form" [disabled]="saving()">
        Créer le lot
      </button>
    </mat-dialog-actions>
  `,
})
export class BatchFormDialog {
  private readonly api = inject(BatchesApi);
  private readonly dialogRef = inject(MatDialogRef<BatchFormDialog, Batch>);

  private readonly buildingsResource = httpResource<Paginated<Building>>(() => ({
    url: '/api/buildings',
    params: { state: 'operational', per_page: 100 },
  }));
  private readonly productionsResource = httpResource<{ data: Production[] }>(
    () => '/api/productions',
  );

  protected readonly buildings = computed(() => this.buildingsResource.value()?.data ?? []);
  protected readonly productions = computed(() => this.productionsResource.value()?.data ?? []);
  protected readonly saving = signal(false);
  protected readonly formError = signal<string | null>(null);
  protected readonly errorMessage = errorMessage;

  protected readonly form = inject(FormBuilder).group({
    code: ['', [Validators.required, Validators.maxLength(30)]],
    production_id: [null as number | null, Validators.required],
    building_id: [null as number | null, Validators.required],
    started_on: [new Date() as Date | null, Validators.required],
    expected_end_on: [null as Date | null, Validators.required],
    initial_headcount: [null as number | null, [Validators.required, Validators.min(1)]],
    initial_avg_weight_kg: [null as number | null, Validators.min(0.1)],
    status: ['planned'],
    notes: [''],
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    const value = this.form.getRawValue();
    this.saving.set(true);
    this.formError.set(null);

    this.api
      .create({
        ...value,
        started_on: toApiDate(value.started_on),
        expected_end_on: toApiDate(value.expected_end_on),
      })
      .subscribe({
        next: (response) => this.dialogRef.close(response.data),
        error: (error: HttpErrorResponse) => {
          this.saving.set(false);
          const unmatched = applyServerErrors(this.form, error);
          // Règle métier (capacité du bâtiment, bâtiment en maintenance…).
          this.formError.set(unmatched[0] ?? (error.status === 422 ? error.error?.message : null));
        },
      });
  }
}
