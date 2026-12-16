import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { catchError, throwError } from 'rxjs';
import { Notifier } from './notifier';

/**
 * Affiche un message pour les erreurs que les écrans ne traitent pas
 * eux-mêmes. Les erreurs de validation de formulaire (422 avec "errors")
 * restent à la charge du formulaire, qui les affiche sous chaque champ.
 */
export const httpErrorInterceptor: HttpInterceptorFn = (request, next) => {
  const notifier = inject(Notifier);

  return next(request).pipe(
    catchError((error: HttpErrorResponse) => {
      const message: string | undefined = error.error?.message;

      switch (true) {
        case error.status === 0:
          notifier.error("Serveur injoignable : vérifiez que l'API Laravel est démarrée.");
          break;
        case error.status === 401:
          break; // géré par l'intercepteur d'authentification
        case error.status === 422 && !error.error?.errors:
          // Règle métier refusée (stock insuffisant, lot clôturé…).
          notifier.error(message ?? 'Opération refusée.');
          break;
        case error.status === 403:
          notifier.error(
            message && message !== 'This action is unauthorized.' ? message : 'Accès refusé.',
          );
          break;
        case error.status === 404:
          notifier.error('Élément introuvable.');
          break;
        case error.status === 409:
          notifier.error(message ?? "Opération impossible dans l'état actuel.");
          break;
        case error.status === 429:
          notifier.error('Trop de tentatives : patientez une minute.');
          break;
        case error.status >= 500:
          notifier.error('Erreur du serveur. Réessayez plus tard.');
          break;
      }

      return throwError(() => error);
    }),
  );
};
