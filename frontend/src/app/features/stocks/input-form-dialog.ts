import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { Input } from '../../core/models';
import { OptionsService } from '../../core/options-service';
import { applyServerErrors, errorMessage, OUTLINE_FIELDS } from '../../shared/forms';

/**
 * Création ou modification de la fiche d'un intrant.
 * La quantité en stock ne se modifie jamais ici : seulement par un mouvement.
 */
@Component({
  selector: 'app-input-form-dialog',
  providers: [OUTLINE_FIELDS],
  imports: [
    ReactiveFormsModule,
    MatButtonModule,
    MatDialogModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatSlideToggleModule,
  ],
  template: `
    <h2 mat-dialog-title>{{ input ? 'Modifier ' + input.name : 'Nouvel intrant' }}</h2>
    <mat-dialog-content>
      <form [formGroup]="form" class="dialog-form" id="input-form" (ngSubmit)="submit()">
        <mat-form-field class="full-width">
          <mat-label>Nom</mat-label>
          <input matInput formControlName="name" placeholder="Provende croissance porc" />
          <mat-error>{{ errorMessage(form.controls.name) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Catégorie</mat-label>
          <mat-select formControlName="category">
            @for (c of options.list('input_categories'); track c.value) {
              <mat-option [value]="c.value">{{ c.label }}</mat-option>
            }
          </mat-select>
          <mat-error>{{ errorMessage(form.controls.category) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Unité</mat-label>
          <input matInput formControlName="unit" placeholder="kg, L, dose…" />
          <mat-hint>Un aliment se gère en kg.</mat-hint>
          <mat-error>{{ errorMessage(form.controls.unit) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Seuil d'alerte</mat-label>
          <input matInput type="number" min="0" formControlName="alert_threshold" />
          <mat-error>{{ errorMessage(form.controls.alert_threshold) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Prix unitaire</mat-label>
          <input matInput type="number" min="0" formControlName="unit_price" />
          <span matTextSuffix>Ar</span>
          <mat-error>{{ errorMessage(form.controls.unit_price) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Conditionnement</mat-label>
          <input matInput type="number" min="0" formControlName="package_size" />
          <mat-hint>ex. sac de 50 kg</mat-hint>
          <mat-error>{{ errorMessage(form.controls.package_size) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Délai de réapprovisionnement</mat-label>
          <input matInput type="number" min="0" formControlName="lead_time_days" />
          <span matTextSuffix>jours</span>
          <mat-error>{{ errorMessage(form.controls.lead_time_days) }}</mat-error>
        </mat-form-field>
        @if (!input) {
          <mat-form-field class="full-width">
            <mat-label>Stock initial</mat-label>
            <input matInput type="number" min="0" formControlName="initial_quantity" />
            <mat-hint>Enregistré comme premier mouvement du journal de stock (scellé).</mat-hint>
            <mat-error>{{ errorMessage(form.controls.initial_quantity) }}</mat-error>
          </mat-form-field>
        } @else {
          <mat-slide-toggle formControlName="is_active" class="full-width"
            >Intrant actif</mat-slide-toggle
          >
        }
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Annuler</button>
      <button mat-flat-button type="submit" form="input-form" [disabled]="saving()">
        Enregistrer
      </button>
    </mat-dialog-actions>
  `,
})
export class InputFormDialog {
  private readonly http = inject(HttpClient);
  private readonly dialogRef = inject(MatDialogRef<InputFormDialog, Input>);
  protected readonly input = inject<Input | null>(MAT_DIALOG_DATA);
  protected readonly options = inject(OptionsService);
  protected readonly errorMessage = errorMessage;
  protected readonly saving = signal(false);

  protected readonly form = inject(FormBuilder).group({
    name: [this.input?.name ?? '', [Validators.required, Validators.maxLength(120)]],
    category: [this.input?.category.value ?? 'feed', Validators.required],
    unit: [this.input?.unit ?? 'kg', Validators.required],
    alert_threshold: [this.input ? Number(this.input.alert_threshold) : 0, Validators.min(0)],
    unit_price: [this.input ? Number(this.input.unit_price) : 0, Validators.min(0)],
    package_size: [
      this.input?.package_size ? Number(this.input.package_size) : (null as number | null),
    ],
    lead_time_days: [this.input?.lead_time_days ?? 7, [Validators.min(0), Validators.max(180)]],
    initial_quantity: [null as number | null, Validators.min(0)],
    is_active: [this.input?.is_active ?? true],
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    const { initial_quantity, is_active, ...fields } = this.form.getRawValue();
    const request = this.input
      ? this.http.patch<{ data: Input }>(`/api/inputs/${this.input.id}`, { ...fields, is_active })
      : this.http.post<{ data: Input }>('/api/inputs', { ...fields, initial_quantity });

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
