import { formatNumber } from '@angular/common';
import { LOCALE_ID, Pipe, PipeTransform, inject } from '@angular/core';

/** Montant en ariary : "2480000.00" → "2 480 000 Ar". */
@Pipe({ name: 'ariary' })
export class AriaryPipe implements PipeTransform {
  private readonly locale = inject(LOCALE_ID);

  transform(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') {
      return '—';
    }

    return `${formatNumber(Number(value), this.locale, '1.0-0')} Ar`;
  }
}
