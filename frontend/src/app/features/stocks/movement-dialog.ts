import { DecimalPipe } from '@angular/common';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { Input, StockMovement } from '../../core/models';
import { applyServerErrors, errorMessage, OUTLINE_FIELDS } from '../../shared/forms';

type MovementType = 'entry' | 'exit' | 'adjustment';

/**
 * Mouvement manuel : réception (achat), sortie (perte, casse) ou inventaire.
 * La date est fixée par le serveur : une écriture du journal ne s'antidate pas.
 */
@Component({
  selector: 'app-movement-dialog',
  providers: [OUTLINE_FIELDS],
  imports: [
    DecimalPipe,
    ReactiveFormsModule,
    MatButtonModule,
    MatDialogModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
  ],
  template: `
    <h2 mat-dialog-title>{{ input.name }}</h2>
    <mat-dialog-content>
      <p class="muted">
        Stock actuel : {{ input.quantity_available | number: '1.0-3' }} {{ input.unit }}
      </p>
      @if (formError()) {
        <p class="form-error" role="alert">{{ formError() }}</p>
      }
      <form [formGroup]="form" class="dialog-form" id="movement-form" (ngSubmit)="submit()">
        <mat-form-field class="full-width">
          <mat-label>Opération</mat-label>
          <mat-select formControlName="type">
            <mat-option value="entry">Réception (achat, livraison)</mat-option>
            <mat-option value="exit">Sortie (perte, casse, produit périmé)</mat-option>
            <mat-option value="adjustment">Inventaire (quantité comptée)</mat-option>
          </mat-select>
        </mat-form-field>

        <mat-form-field>
          <mat-label>{{ quantityLabel() }}</mat-label>
          <input matInput type="number" min="0" formControlName="quantity" />
          <span matTextSuffix>{{ input.unit }}</span>
          <mat-error>{{ errorMessage(form.controls.quantity) }}</mat-error>
        </mat-form-field>

        @if (type() === 'entry') {
          <mat-form-field>
            <mat-label>Prix d'achat unitaire</mat-label>
            <input matInput type="number" min="0" formControlName="unit_price" />
            <span matTextSuffix>Ar / {{ input.unit }}</span>
            <mat-hint>Crée automatiquement la dépense d'achat.</mat-hint>
            <mat-error>{{ errorMessage(form.controls.unit_price) }}</mat-error>
          </mat-form-field>
        }

        <mat-form-field class="full-width">
          <mat-label>{{
            type() === 'entry' ? 'Référence (bon de livraison…)' : 'Motif (obligatoire)'
          }}</mat-label>
          <input matInput formControlName="reason" />
          <mat-error>{{ errorMessage(form.controls.reason) }}</mat-error>
        </mat-form-field>
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Annuler</button>
      <button mat-flat-button type="submit" form="movement-form" [disabled]="saving()">
        Enregistrer
      </button>
    </mat-dialog-actions>
  `,
})
export class MovementDialog {
  private readonly http = inject(HttpClient);
  private readonly dialogRef = inject(MatDialogRef<MovementDialog, StockMovement>);
  protected readonly input = inject<Input>(MAT_DIALOG_DATA);
  protected readonly errorMessage = errorMessage;
  protected readonly saving = signal(false);
  protected readonly formError = signal<string | null>(null);

  protected readonly form = inject(FormBuilder).group({
    type: ['entry' as MovementType, Validators.required],
    quantity: [null as number | null, [Validators.required, Validators.min(0)]],
    unit_price: [Number(this.input.unit_price) as number | null],
    reason: [''],
  });

  protected readonly type = toSignal(this.form.controls.type.valueChanges, {
    initialValue: 'entry' as MovementType,
  });

  protected readonly quantityLabel = computed(
    () =>
      ({ entry: 'Quantité reçue', exit: 'Quantité sortie', adjustment: 'Quantité comptée' })[
        this.type() ?? 'entry'
      ],
  );

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    const value = this.form.getRawValue();
    this.saving.set(true);
    this.formError.set(null);

    this.http
      .post<{ data: StockMovement }>(`/api/inputs/${this.input.id}/movements`, {
        type: value.type,
        quantity: value.quantity,
        reason: value.reason || null,
        ...(value.type === 'entry' ? { unit_price: value.unit_price } : {}),
      })
      .subscribe({
        next: ({ data }) => this.dialogRef.close(data),
        error: (e: HttpErrorResponse) => {
          this.saving.set(false);
          applyServerErrors(this.form, e);
          if (e.status === 422 && !e.error?.errors) {
            this.formError.set(e.error?.message);
          }
        },
      });
  }
}
