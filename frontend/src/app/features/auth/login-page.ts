import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, input, isDevMode, signal } from '@angular/core';
import { takeUntilDestroyed, toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { Router } from '@angular/router';
import { AuthService } from '../../core/auth/auth-service';
import { BrandLogo } from '../../shared/brand-logo';
import { PigMascot } from '../../shared/pig-mascot/pig-mascot';
import { gazeFromText, LoginOutcome, resolvePigMood } from '../../shared/pig-mascot/pig-mood';

/** Comptes du jeu de démonstration (affichés en développement seulement). */
const DEMO_ACCOUNTS = [
  { name: 'Haingo', role: 'Responsable', farm: 'Soamiafara', email: 'haingo@soamiafara.test' },
  { name: 'Tojo', role: 'Technicien', farm: 'Soamiafara', email: 'tojo@soamiafara.test' },
  { name: 'Fanja', role: 'Responsable', farm: 'Tsarahonenana', email: 'fanja@tsarahonenana.test' },
  { name: 'Admin', role: 'Administrateur', farm: 'Plateforme', email: 'admin@kisoa.test' },
];

/** Temps laissé au cochon pour exprimer sa joie avant d'ouvrir l'application. */
const CELEBRATION_MS = 1400;

@Component({
  selector: 'app-login-page',
  imports: [
    ReactiveFormsModule,
    MatButtonModule,
    MatFormFieldModule,
    MatIconModule,
    MatInputModule,
    MatProgressSpinnerModule,
    BrandLogo,
    PigMascot,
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

  // --- État du cochon ---------------------------------------------------------
  protected readonly focus = signal<'email' | 'password' | null>(null);
  protected readonly outcome = signal<LoginOutcome>('none');
  protected readonly welcomeName = signal('');
  private readonly email = toSignal(this.form.controls.email.valueChanges, { initialValue: '' });

  protected readonly mood = computed(() =>
    resolvePigMood({
      focus: this.focus(),
      passwordHidden: this.hidePassword(),
      outcome: this.outcome(),
    }),
  );
  protected readonly gaze = computed(() => gazeFromText(this.email()));

  constructor() {
    // Le cochon sèche ses larmes dès que l'utilisateur corrige sa saisie.
    this.form.valueChanges.pipe(takeUntilDestroyed()).subscribe(() => {
      if (this.outcome() === 'failed') {
        this.outcome.set('none');
      }
    });
  }

  protected fillDemo(email: string): void {
    this.form.setValue({ email, password: 'Kisoa2026!' });
  }

  protected submit(): void {
    if (this.loading() || this.outcome() === 'succeeded') {
      return;
    }

    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    this.loading.set(true);
    this.error.set(null);
    this.outcome.set('none');
    const { email, password } = this.form.getRawValue();

    this.auth.login(email, password).subscribe({
      next: (user) => {
        this.loading.set(false);
        this.welcomeName.set(user.name.split(' ')[0]);
        this.outcome.set('succeeded');

        // La joie du cochon reste visible un instant, sauf si l'utilisateur
        // a demandé à son système de réduire les animations.
        const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
        setTimeout(
          () => this.router.navigateByUrl(this.returnUrl() ?? this.auth.homeUrl()),
          reduceMotion ? 0 : CELEBRATION_MS,
        );
      },
      error: (e: HttpErrorResponse) => {
        this.loading.set(false);
        this.outcome.set('failed');
        this.error.set(this.messageFor(e));
      },
    });
  }

  private messageFor(e: HttpErrorResponse): string {
    // 422 : identifiants invalides ; 403 : compte ou exploitation désactivé.
    if (e.status === 422 || e.status === 403) {
      return e.error?.errors?.email?.[0] ?? e.error?.message ?? 'Connexion refusée.';
    }

    if (e.status === 429) {
      return 'Trop de tentatives : patientez une minute avant de réessayer.';
    }

    return 'Connexion impossible pour le moment.';
  }
}
