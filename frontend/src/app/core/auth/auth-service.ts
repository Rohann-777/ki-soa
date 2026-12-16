import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { Observable, map, tap } from 'rxjs';
import { LoginResponse, Role, User } from '../models';

interface Session {
  token: string;
  expiresAt: string;
  user: User;
}

const STORAGE_KEY = 'kisoa.session';

/**
 * Session de l'utilisateur : jeton Sanctum + profil.
 *
 * Le jeton est conservé dans le localStorage pour survivre à un rechargement
 * de page. Contrepartie : un script injecté (XSS) pourrait le lire. Angular
 * échappe automatiquement toutes les interpolations ({{ }}), et le jeton
 * expire au bout de 8 h côté serveur, ce qui limite ce risque.
 *
 * Masquer un bouton selon le rôle n'est qu'un confort d'interface :
 * le serveur revérifie chaque droit (Policies, middleware).
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly router = inject(Router);

  private readonly session = signal<Session | null>(this.restore());

  readonly user = computed(() => this.session()?.user ?? null);
  readonly isAuthenticated = computed(() => this.session() !== null);
  readonly role = computed<Role | null>(() => this.user()?.role.value ?? null);
  readonly isAdmin = computed(() => this.role() === 'admin');
  readonly isManager = computed(() => this.role() === 'manager');

  /** Jeton valide, ou null s'il est absent ou expiré. */
  token(): string | null {
    const session = this.session();

    if (!session || new Date(session.expiresAt) <= new Date()) {
      return null;
    }

    return session.token;
  }

  login(email: string, password: string): Observable<User> {
    return this.http
      .post<LoginResponse>('/api/auth/login', { email, password, device_name: 'kisoa-web' })
      .pipe(
        tap((response) =>
          this.store({
            token: response.token,
            expiresAt: response.expires_at,
            user: response.user,
          }),
        ),
        map((response) => response.user),
      );
  }

  /** Révoque le jeton côté serveur (si possible), puis vide la session locale. */
  logout(): void {
    if (this.token()) {
      this.http.post('/api/auth/logout', {}).subscribe({ error: () => undefined });
    }

    this.clear();
    this.router.navigate(['/login']);
  }

  /** Vide la session locale sans appel au serveur (jeton expiré ou révoqué). */
  clear(): void {
    localStorage.removeItem(STORAGE_KEY);
    this.session.set(null);
  }

  /** Page d'accueil selon le rôle. */
  homeUrl(): string {
    return this.isAdmin() ? '/admin' : '/dashboard';
  }

  private store(session: Session): void {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(session));
    this.session.set(session);
  }

  private restore(): Session | null {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      const session = raw ? (JSON.parse(raw) as Session) : null;

      if (session && new Date(session.expiresAt) > new Date()) {
        return session;
      }
    } catch {
      // Contenu illisible : on repart d'une session vide.
    }

    localStorage.removeItem(STORAGE_KEY);

    return null;
  }
}
