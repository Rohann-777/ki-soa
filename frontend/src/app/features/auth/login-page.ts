import { HttpErrorResponse } from '@angular/common/http';
import { Component, inject, input, isDevMode, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { Router } from '@angular/router';
import { AuthService } from '../../core/auth/auth-service';

/** Comptes du jeu de démonstration (affichés en développement seulement). */
const DEMO_ACCOUNTS = [
  { label: 'Responsable — Soamiafara', email: 'haingo@soamiafara.test' },
  { label: 'Technicien — Soamiafara', email: 'tojo@soamiafara.test' },
  { label: 'Responsable — Tsarahonenana', email: 'fanja@tsarahonenana.test' },
  { label: 'Administrateur', email: 'admin@kisoa.test' },
];

@Component({
  selector: 'app-login-page',
  imports: [
    ReactiveFormsModule,
    MatButtonModule,
    MatCardModule,
    MatFormFieldModule,
    MatIconModule,
    MatInputModule,
    MatProgressBarModule,
  ],
  templateUrl: './login-page.html',
  styleUrl: './login-page.scss',
})
export class LoginPage {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  /** Paramètres d'URL (liés automatiquement grâce à withComponentInputBinding). */
  readonly returnUrl = input<string>();
  readonly expired = input<string>();

  protected readonly form = inject(FormBuilder).nonNullable.group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', Validators.required],
  });
  protected readonly loading = signal(false);
  protected readonly error = signal<string | null>(null);
  protected readonly hidePassword = signal(true);
  protected readonly demoAccounts = isDevMode() ? DEMO_ACCOUNTS : [];

  protected fillDemo(email: string): void {
    this.form.setValue({ email, password: 'Kisoa2026!' });
  }

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    this.loading.set(true);
    this.error.set(null);
    const { email, password } = this.form.getRawValue();

    this.auth.login(email, password).subscribe({
      next: () => this.router.navigateByUrl(this.returnUrl() ?? this.auth.homeUrl()),
      error: (e: HttpErrorResponse) => {
        this.loading.set(false);
        // 422 : identifiants invalides ; 403 : compte ou exploitation désactivé.
        if (e.status === 422 || e.status === 403) {
          this.error.set(e.error?.errors?.email?.[0] ?? e.error?.message ?? 'Connexion refusée.');
        }
      },
    });
  }
}
