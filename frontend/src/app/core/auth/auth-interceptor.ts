import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { AuthService } from './auth-service';

/**
 * Ajoute l'en-tête "Authorization: Bearer <jeton>" à chaque appel de l'API.
 * Si le serveur répond 401 (jeton expiré ou révoqué, compte supprimé),
 * la session locale est vidée et l'utilisateur renvoyé vers la connexion.
 */
export const authInterceptor: HttpInterceptorFn = (request, next) => {
  const auth = inject(AuthService);
  const router = inject(Router);
  const token = auth.token();

  if (token && request.url.startsWith('/api/')) {
    request = request.clone({ setHeaders: { Authorization: `Bearer ${token}` } });
  }

  return next(request).pipe(
    catchError((error: HttpErrorResponse) => {
      if (error.status === 401 && !request.url.endsWith('/auth/login')) {
        auth.clear();
        router.navigate(['/login'], { queryParams: { expired: 1 } });
      }

      return throwError(() => error);
    }),
  );
};
