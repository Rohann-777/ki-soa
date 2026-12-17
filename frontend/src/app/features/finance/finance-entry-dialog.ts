import { HttpClient, HttpErrorResponse, httpResource } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatDatepickerModule } from '@angular/material/datepicker';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { Batch, FinanceEntry, Paginated } from '../../core/models';
import { OptionsService } from '../../core/options-service';
import { applyServerErrors, errorMessage, toApiDate, OUTLINE_FIELDS } from '../../shared/forms';

export interface FinanceEntryDialogData {
  kind: 'expenses' | 'revenues';
  entry: FinanceEntry | null;
}

/** Saisie manuelle d'une dépense (main-d'œuvre, énergie…) ou d'une recette (fumier…). */
@Component({
  selector: 'app-finance-entry-dialog',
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
    <h2 mat-dialog-title>
      {{ data.entry ? 'Modifier' : 'Nouvelle' }} {{ isExpense ? 'dépense' : 'recette' }}
    </h2>
    <mat-dialog-content>
      <form [formGroup]="form" class="dialog-form" id="finance-form" (ngSubmit)="submit()">
        <mat-form-field>
          <mat-label>Catégorie</mat-label>
          <mat-select formControlName="category">
            @for (c of categories(); track c.value) {
              <mat-option [value]="c.value">{{ c.label }}</mat-option>
            }
          </mat-select>
          <mat-error>{{ errorMessage(form.controls.category) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Montant</mat-label>
          <input matInput type="number" min="0" step="1000" formControlName="amount" />
          <span matTextSuffix>Ar</span>
          <mat-error>{{ errorMessage(form.controls.amount) }}</mat-error>
        </mat-form-field>
        <mat-form-field class="full-width">
          <mat-label>Libellé</mat-label>
          <input matInput formControlName="label" />
          <mat-error>{{ errorMessage(form.controls.label) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Date</mat-label>
          <input matInput [matDatepicker]="picker" formControlName="date" />
          <mat-datepicker-toggle matIconSuffix [for]="picker" />
          <mat-datepicker #picker />
          <mat-error>{{ errorMessage(form.controls.date) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Lot concerné (facultatif)</mat-label>
          <mat-select formControlName="batch_id">
            <mat-option [value]="null">Aucun (charge générale)</mat-option>
            @for (b of batches(); track b.id) {
              <mat-option [value]="b.id">{{ b.code }}</mat-option>
            }
          </mat-select>
        </mat-form-field>
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Annuler</button>
      <button mat-flat-button type="submit" form="finance-form" [disabled]="saving()">
        Enregistrer
      </button>
    </mat-dialog-actions>
  `,
})
export class FinanceEntryDialog {
  private readonly http = inject(HttpClient);
  private readonly dialogRef = inject(MatDialogRef<FinanceEntryDialog, FinanceEntry>);
  protected readonly data = inject<FinanceEntryDialogData>(MAT_DIALOG_DATA);
  private readonly options = inject(OptionsService);
  protected readonly isExpense = this.data.kind === 'expenses';
  protected readonly errorMessage = errorMessage;
  protected readonly saving = signal(false);

  protected readonly categories = computed(() =>
    this.options.list(this.isExpense ? 'expense_categories' : 'revenue_categories'),
  );
  private readonly batchesResource = httpResource<Paginated<Batch>>(() => ({
    url: '/api/batches',
    params: { per_page: 100 },
  }));
  protected readonly batches = computed(() => this.batchesResource.value()?.data ?? []);

  private readonly entry = this.data.entry;
  protected readonly form = inject(FormBuilder).group({
    category: [this.entry?.category.value ?? (null as string | null), Validators.required],
    label: [this.entry?.label ?? '', [Validators.required, Validators.maxLength(160)]],
    amount: [
      this.entry ? Number(this.entry.amount) : (null as number | null),
      [Validators.required, Validators.min(1)],
    ],
    date: [
      new Date(this.entry?.spent_on ?? this.entry?.received_on ?? Date.now()) as Date | null,
      Validators.required,
    ],
    batch_id: [this.entry?.batch?.id ?? (null as number | null)],
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const { date, ...value } = this.form.getRawValue();
    const payload = { ...value, [this.isExpense ? 'spent_on' : 'received_on']: toApiDate(date) };
    const url = `/api/${this.data.kind}`;
    const request = this.entry
      ? this.http.patch<{ data: FinanceEntry }>(`${url}/${this.entry.id}`, payload)
      : this.http.post<{ data: FinanceEntry }>(url, payload);

    this.saving.set(true);
    request.subscribe({
      next: ({ data }) => this.dialogRef.close(data),
      error: (e: HttpErrorResponse) => {
        this.saving.set(false);
        const unmatched = applyServerErrors(this.form, e);
        if (unmatched.length) {
          this.form.controls.date.setErrors({ server: unmatched[0] });
        }
      },
    });
  }
}
