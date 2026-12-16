import { ChangeDetectionStrategy, Component } from '@angular/core';

/**
 * Logo de Ki'soa : une tête de cochon sur une pastille en dégradé rose.
 * Taille réglable par la variable CSS --brand-logo-size (40px par défaut).
 */
@Component({
  selector: 'app-brand-logo',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { 'aria-hidden': 'true' },
  template: `
    <svg viewBox="0 0 64 64" focusable="false">
      <path d="M14 24Q12 11 22 9Q26 16 25 22Z" fill="#ffd9e2" />
      <path d="M50 24Q52 11 42 9Q38 16 39 22Z" fill="#ffd9e2" />
      <ellipse cx="32" cy="35" rx="20" ry="18" fill="#ffecef" />
      <ellipse cx="25" cy="30" rx="2.6" ry="3.2" fill="#4a2440" />
      <ellipse cx="39" cy="30" rx="2.6" ry="3.2" fill="#4a2440" />
      <ellipse cx="32" cy="40" rx="8.5" ry="6" fill="#ff84ae" />
      <ellipse cx="29" cy="40" rx="1.5" ry="2.3" fill="#ad2862" />
      <ellipse cx="35" cy="40" rx="1.5" ry="2.3" fill="#ad2862" />
    </svg>
  `,
  styles: `
    :host {
      flex: none;
      display: inline-grid;
      place-items: center;
      width: var(--brand-logo-size, 40px);
      aspect-ratio: 1;
      border-radius: 30%;
      background: var(--kisoa-gradient);
      box-shadow: 0 6px 16px -6px rgb(173 40 98 / 50%);
    }

    svg {
      display: block;
      width: 100%;
      height: 100%;
    }
  `,
})
export class BrandLogo {}
