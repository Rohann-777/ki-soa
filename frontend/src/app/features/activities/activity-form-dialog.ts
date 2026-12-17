import { HttpClient, HttpErrorResponse, httpResource } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { AuthService } from '../../core/auth/auth-service';
import { Activity, Batch, Paginated, StaffMember } from '../../core/models';
import { OptionsService } from '../../core/options-service';
import {
  applyServerErrors,
  errorMessage,
  nowForInput,
  toApiDateTime,
  OUTLINE_FIELDS,
} from '../../shared/forms';

/** Saisie ou correction d'une activité technique. */
@Component({
  selector: 'app-activity-form-dialog',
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
    <h2 mat-dialog-title>{{ activity ? "Corriger l'activité" : 'Nouvelle activité' }}</h2>
    <mat-dialog-content>
      @if (formError()) {
        <p class="form-error" role="alert">{{ formError() }}</p>
      }
      <form [formGroup]="form" class="dialog-form" id="activity-form" (ngSubmit)="submit()">
        @if (!activity) {
          <mat-form-field class="full-width">
            <mat-label>Lot</mat-label>
            <mat-select formControlName="batch_id">
              @for (b of batches(); track b.id) {
                <mat-option [value]="b.id"
                  >{{ b.code }} — {{ b.building.name }} ({{ b.status.label }})</mat-option
                >
              }
            </mat-select>
            <mat-error>{{ errorMessage(form.controls.batch_id) }}</mat-error>
          </mat-form-field>
        }
        <mat-form-field>
          <mat-label>Type</mat-label>
          <mat-select formControlName="type">
            @for (t of options.list('activity_types'); track t.value) {
              <mat-option [value]="t.value">{{ t.label }}</mat-option>
            }
          </mat-select>
          <mat-error>{{ errorMessage(form.controls.type) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Date et heure</mat-label>
          <input matInput type="datetime-local" formControlName="performed_at" />
          <mat-error>{{ errorMessage(form.controls.performed_at) }}</mat-error>
        </mat-form-field>
        @if (auth.isManager()) {
          <mat-form-field>
            <mat-label>Réalisée par</mat-label>
            <mat-select formControlName="user_id">
              @for (s of staff(); track s.id) {
                <mat-option [value]="s.id">{{ s.name }} ({{ s.role.label }})</mat-option>
              }
            </mat-select>
            <mat-error>{{ errorMessage(form.controls.user_id) }}</mat-error>
          </mat-form-field>
        }
        <mat-form-field>
          <mat-label>Coût</mat-label>
          <input matInput type="number" min="0" step="1000" formControlName="cost" />
          <span matTextSuffix>Ar</span>
          <mat-hint>Un coût crée la dépense correspondante.</mat-hint>
          <mat-error>{{ errorMessage(form.controls.cost) }}</mat-error>
        </mat-form-field>
        <mat-form-field class="full-width">
          <mat-label>Description</mat-label>
          <textarea matInput rows="3" formControlName="description"></textarea>
          <mat-error>{{ errorMessage(form.controls.description) }}</mat-error>
        </mat-form-field>
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Annuler</button>
      <button mat-flat-button type="submit" form="activity-form" [disabled]="saving()">
        Enregistrer
      </button>
    </mat-dialog-actions>
  `,
})
export class ActivityFormDialog {
  private readonly http = inject(HttpClient);
  private readonly dialogRef = inject(MatDialogRef<ActivityFormDialog, Activity>);
  protected readonly activity = inject<Activity | null>(MAT_DIALOG_DATA);
  protected readonly auth = inject(AuthService);
  protected readonly options = inject(OptionsService);
  protected readonly errorMessage = errorMessage;
  protected readonly saving = signal(false);
  protected readonly formError = signal<string | null>(null);

  // Lots qui acceptent une activité : planifiés (préparation) et en cours.
  private readonly batchesResource = httpResource<Paginated<Batch>>(() =>
    this.activity ? undefined : { url: '/api/batches', params: { per_page: 100 } },
  );
  protected readonly batches = computed(() =>
    (this.batchesResource.value()?.data ?? []).filter(
      (b) => b.status.value === 'active' || b.status.value === 'planned',
    ),
  );

  private readonly staffResource = httpResource<{ data: StaffMember[] }>(() =>
    this.auth.isManager() ? '/api/staff' : undefined,
  );
  protected readonly staff = computed(() => this.staffResource.value()?.data ?? []);

  protected readonly form = inject(FormBuilder).group({
    batch_id: [null as number | null, this.activity ? [] : [Validators.required]],
    type: [this.activity?.type.value ?? 'cleaning', Validators.required],
    performed_at: [
      this.activity ? this.activity.performed_at.slice(0, 16) : nowForInput(),
      Validators.required,
    ],
    user_id: [this.activity?.user.id ?? this.auth.user()?.id ?? null],
    cost: [this.activity ? Number(this.activity.cost) : 0, Validators.min(0)],
    description: [this.activity?.description ?? '', Validators.maxLength(2000)],
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    const { batch_id, user_id, ...value } = this.form.getRawValue();
    const payload = {
      ...value,
      performed_at: toApiDateTime(value.performed_at),
      // Un technicien saisit toujours en son nom : on n'envoie pas user_id.
      ...(this.auth.isManager() ? { user_id } : {}),
    };

    const request = this.activity
      ? this.http.patch<{ data: Activity }>(`/api/activities/${this.activity.id}`, payload)
      : this.http.post<{ data: Activity }>('/api/activities', { ...payload, batch_id });

    this.saving.set(true);
    this.formError.set(null);
    request.subscribe({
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
