import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatDatepickerModule } from '@angular/material/datepicker';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { Building } from '../../core/models';
import { OptionsService } from '../../core/options-service';
import { applyServerErrors, errorMessage, toApiDate, OUTLINE_FIELDS } from '../../shared/forms';

@Component({
  selector: 'app-building-form-dialog',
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
    <h2 mat-dialog-title>{{ building ? 'Modifier ' + building.code : 'Nouveau bâtiment' }}</h2>
    <mat-dialog-content>
      <form [formGroup]="form" class="dialog-form" id="building-form" (ngSubmit)="submit()">
        <mat-form-field>
          <mat-label>Code</mat-label>
          <input matInput formControlName="code" placeholder="ENG-04" />
          <mat-error>{{ errorMessage(form.controls.code) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Nom</mat-label>
          <input matInput formControlName="name" />
          <mat-error>{{ errorMessage(form.controls.name) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Type</mat-label>
          <mat-select formControlName="type">
            @for (t of options.list('building_types'); track t.value) {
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
          <mat-label>État</mat-label>
          <mat-select formControlName="state">
            @for (s of options.list('building_states'); track s.value) {
              <mat-option [value]="s.value">{{ s.label }}</mat-option>
            }
          </mat-select>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Mise en service</mat-label>
          <input matInput [matDatepicker]="picker" formControlName="commissioned_on" />
          <mat-datepicker-toggle matIconSuffix [for]="picker" />
          <mat-datepicker #picker />
          <mat-error>{{ errorMessage(form.controls.commissioned_on) }}</mat-error>
        </mat-form-field>
        <mat-form-field class="full-width">
          <mat-label>Emplacement</mat-label>
          <input matInput formControlName="location" />
        </mat-form-field>
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Annuler</button>
      <button mat-flat-button type="submit" form="building-form" [disabled]="saving()">
        Enregistrer
      </button>
    </mat-dialog-actions>
  `,
})
export class BuildingFormDialog {
  private readonly http = inject(HttpClient);
  private readonly dialogRef = inject(MatDialogRef<BuildingFormDialog, Building>);
  protected readonly building = inject<Building | null>(MAT_DIALOG_DATA);
  protected readonly options = inject(OptionsService);
  protected readonly errorMessage = errorMessage;
  protected readonly saving = signal(false);

  protected readonly form = inject(FormBuilder).group({
    code: [this.building?.code ?? '', [Validators.required, Validators.maxLength(20)]],
    name: [this.building?.name ?? '', [Validators.required, Validators.maxLength(120)]],
    type: [this.building?.type.value ?? 'finishing', Validators.required],
    capacity: [
      this.building?.capacity ?? (null as number | null),
      [Validators.required, Validators.min(1)],
    ],
    state: [this.building?.state.value ?? 'operational'],
    commissioned_on: [
      this.building?.commissioned_on
        ? new Date(this.building.commissioned_on)
        : (null as Date | null),
    ],
    location: [this.building?.location ?? ''],
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const value = this.form.getRawValue();
    const payload = {
      ...value,
      commissioned_on: toApiDate(value.commissioned_on),
      location: value.location || null,
    };
    const request = this.building
      ? this.http.patch<{ data: Building }>(`/api/buildings/${this.building.id}`, payload)
      : this.http.post<{ data: Building }>('/api/buildings', payload);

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
