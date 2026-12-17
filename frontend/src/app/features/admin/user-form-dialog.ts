import { HttpClient, HttpErrorResponse, httpResource } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { Farm, Paginated, User } from '../../core/models';
import { OptionsService } from '../../core/options-service';
import { applyServerErrors, errorMessage, OUTLINE_FIELDS } from '../../shared/forms';

/**
 * Création ou modification d'un compte par l'administrateur.
 * Règles appliquées par l'API : l'exploitation d'un compte ne change pas,
 * un compte d'exploitation ne devient pas administrateur, désactiver un
 * compte révoque ses jetons.
 */
@Component({
  selector: 'app-user-form-dialog',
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
    <h2 mat-dialog-title>{{ user ? user.name : 'Nouveau compte' }}</h2>
    <mat-dialog-content>
      @if (formError()) {
        <p class="form-error" role="alert">{{ formError() }}</p>
      }
      <form [formGroup]="form" class="dialog-form" id="user-form" (ngSubmit)="submit()">
        <mat-form-field>
          <mat-label>Nom</mat-label>
          <input matInput formControlName="name" />
          <mat-error>{{ errorMessage(form.controls.name) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>E-mail</mat-label>
          <input matInput type="email" formControlName="email" />
          <mat-error>{{ errorMessage(form.controls.email) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>{{ user ? 'Nouveau mot de passe (facultatif)' : 'Mot de passe' }}</mat-label>
          <input matInput type="password" formControlName="password" autocomplete="new-password" />
          <mat-hint>8 caractères minimum, lettres et chiffres.</mat-hint>
          <mat-error>{{ errorMessage(form.controls.password) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Téléphone</mat-label>
          <input matInput formControlName="phone" placeholder="+261 34 00 000 00" />
          <mat-hint>Chiffré en base de données (AES-256).</mat-hint>
          <mat-error>{{ errorMessage(form.controls.phone) }}</mat-error>
        </mat-form-field>
        <mat-form-field>
          <mat-label>Rôle</mat-label>
          <mat-select formControlName="role">
            @for (r of roles(); track r.value) {
              <mat-option [value]="r.value">{{ r.label }}</mat-option>
            }
          </mat-select>
          <mat-error>{{ errorMessage(form.controls.role) }}</mat-error>
        </mat-form-field>
        @if (!user && role() !== 'admin') {
          <mat-form-field>
            <mat-label>Exploitation</mat-label>
            <mat-select formControlName="farm_id">
              @for (f of farms(); track f.id) {
                <mat-option [value]="f.id">{{ f.name }}</mat-option>
              }
            </mat-select>
            <mat-error>{{ errorMessage(form.controls.farm_id) }}</mat-error>
          </mat-form-field>
        }
        <mat-slide-toggle formControlName="is_active" class="full-width"
          >Compte actif</mat-slide-toggle
        >
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button mat-dialog-close>Annuler</button>
      <button mat-flat-button type="submit" form="user-form" [disabled]="saving()">
        Enregistrer
      </button>
    </mat-dialog-actions>
  `,
})
export class UserFormDialog {
  private readonly http = inject(HttpClient);
  private readonly dialogRef = inject(MatDialogRef<UserFormDialog, User>);
  protected readonly user = inject<User | null>(MAT_DIALOG_DATA);
  private readonly options = inject(OptionsService);
  protected readonly errorMessage = errorMessage;
  protected readonly saving = signal(false);
  protected readonly formError = signal<string | null>(null);

  private readonly farmsResource = httpResource<Paginated<Farm>>(() =>
    this.user ? undefined : '/api/admin/farms',
  );
  protected readonly farms = computed(() => this.farmsResource.value()?.data ?? []);

  /** Rôles proposés : un compte d'exploitation reste un compte d'exploitation. */
  protected readonly roles = computed(() =>
    this.options
      .list('user_roles')
      .filter((r) => !this.user || (this.user.role.value === 'admin') === (r.value === 'admin')),
  );

  protected readonly form = inject(FormBuilder).group({
    name: [this.user?.name ?? '', [Validators.required, Validators.maxLength(120)]],
    email: [this.user?.email ?? '', [Validators.required, Validators.email]],
    password: ['', this.user ? [] : [Validators.required]],
    phone: [this.user?.phone ?? ''],
    role: [this.user?.role.value ?? 'technician', Validators.required],
    farm_id: [null as number | null],
    is_active: [this.user?.is_active ?? true],
  });

  protected readonly role = toSignal(this.form.controls.role.valueChanges, {
    initialValue: this.form.controls.role.value,
  });

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const { password, farm_id, phone, ...value } = this.form.getRawValue();
    const payload = {
      ...value,
      phone: phone || null,
      ...(password ? { password } : {}),
      ...(!this.user && value.role !== 'admin' ? { farm_id } : {}),
    };
    const request = this.user
      ? this.http.patch<{ data: User }>(`/api/admin/users/${this.user.id}`, payload)
      : this.http.post<{ data: User }>('/api/admin/users', payload);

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
