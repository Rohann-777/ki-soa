import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { Role } from '../models';
import { AuthService } from './auth-service';

/** Page réservée aux utilisateurs connectés. */
export const authGuard: CanActivateFn = (_route, state) => {
  const auth = inject(AuthService);

  return auth.token()
    ? true
    : inject(Router).createUrlTree(['/login'], { queryParams: { returnUrl: state.url } });
};

/** Page de connexion : inutile si l'on est déjà connecté. */
export const guestGuard: CanActivateFn = () => {
  const auth = inject(AuthService);

  return auth.token() ? inject(Router).parseUrl(auth.homeUrl()) : true;
};

/**
 * Page réservée à certains rôles. Confort de navigation uniquement :
 * l'API refuse de toute façon les actions non autorisées.
 */
export function roleGuard(...roles: Role[]): CanActivateFn {
  return () => {
    const auth = inject(AuthService);
    const role = auth.role();

    return role && roles.includes(role) ? true : inject(Router).parseUrl(auth.homeUrl());
  };
}
