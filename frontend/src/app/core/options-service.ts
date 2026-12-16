import { httpResource } from '@angular/common/http';
import { Injectable, computed, inject } from '@angular/core';
import { AuthService } from './auth/auth-service';
import { Option, Options } from './models';

/**
 * Listes de valeurs (types, catégories, statuts) fournies par l'API à partir
 * des enums PHP. Chargées une seule fois, après la connexion.
 */
@Injectable({ providedIn: 'root' })
export class OptionsService {
  private readonly auth = inject(AuthService);

  // Pas de requête tant que l'utilisateur n'est pas connecté (sinon : 401).
  private readonly resource = httpResource<{ data: Options }>(() =>
    this.auth.isAuthenticated() ? '/api/options' : undefined,
  );

  readonly options = computed(() => this.resource.value()?.data);

  list(name: keyof Options): Option[] {
    return this.options()?.[name] ?? [];
  }
}
