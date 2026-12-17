import { HttpErrorResponse } from '@angular/common/http';
import { AbstractControl, FormGroup } from '@angular/forms';
import { MAT_FORM_FIELD_DEFAULT_OPTIONS } from '@angular/material/form-field';

/** Champs de saisie en style « contour » (à placer dans les providers d'un composant). */
export const OUTLINE_FIELDS = {
  provide: MAT_FORM_FIELD_DEFAULT_OPTIONS,
  useValue: { appearance: 'outline' },
};

/**
 * Message à afficher sous un champ : erreur renvoyée par Laravel (422) en
 * priorité, sinon erreur de validation locale.
 */
export function errorMessage(control: AbstractControl | null): string {
  const errors = control?.errors;

  if (!errors) {
    return '';
  }
  if (errors['server']) {
    return errors['server'];
  }
  if (errors['required']) {
    return 'Ce champ est obligatoire.';
  }
  if (errors['email']) {
    return 'Adresse e-mail invalide.';
  }
  if (errors['min']) {
    return `Valeur minimale : ${errors['min'].min}.`;
  }
  if (errors['max']) {
    return `Valeur maximale : ${errors['max'].max}.`;
  }
  if (errors['maxlength']) {
    return `${errors['maxlength'].requiredLength} caractères au maximum.`;
  }

  return 'Valeur invalide.';
}

/**
 * Reporte les erreurs de validation de Laravel ({ errors: { champ: [message] } })
 * sur les champs du formulaire. Renvoie les messages des champs absents du
 * formulaire, à afficher globalement.
 */
export function applyServerErrors(form: FormGroup, error: unknown): string[] {
  if (!(error instanceof HttpErrorResponse) || error.status !== 422 || !error.error?.errors) {
    return [];
  }

  const unmatched: string[] = [];

  for (const [field, messages] of Object.entries(error.error.errors as Record<string, string[]>)) {
    const control = form.get(field);

    if (control) {
      control.setErrors({ server: messages[0] });
      control.markAsTouched();
    } else {
      unmatched.push(messages[0]);
    }
  }

  return unmatched;
}

/** Date locale → "AAAA-MM-JJ" (sans décalage de fuseau). */
export function toApiDate(date: Date | string | null | undefined): string | null {
  if (!date) {
    return null;
  }
  if (typeof date === 'string') {
    return date.slice(0, 10);
  }

  const pad = (n: number) => String(n).padStart(2, '0');

  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** Valeur d'un <input type="datetime-local"> → "AAAA-MM-JJ HH:MM:00". */
export function toApiDateTime(local: string | null | undefined): string | null {
  return local ? `${local.replace('T', ' ')}:00`.slice(0, 19) : null;
}

/** Maintenant, au format attendu par <input type="datetime-local">. */
export function nowForInput(): string {
  const now = new Date();
  now.setMinutes(now.getMinutes() - now.getTimezoneOffset());

  return now.toISOString().slice(0, 16);
}

/** Retire les valeurs vides (paramètres de filtre d'une URL). */
export function cleanParams(
  params: Record<string, string | number | null | undefined>,
): Record<string, string | number> {
  return Object.fromEntries(
    Object.entries(params).filter(([, v]) => v !== null && v !== undefined && v !== ''),
  ) as Record<string, string | number>;
}
