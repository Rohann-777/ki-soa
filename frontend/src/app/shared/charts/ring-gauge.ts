import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { MatIconModule } from '@angular/material/icon';

/** Couleur de l'anneau ; le fond de l'anneau est un ton clair de la même teinte. */
export type GaugeTone = 'brand' | 'ok' | 'warning' | 'danger' | 'neutral';

const RADIUS = 50;
const CIRCUMFERENCE = 2 * Math.PI * RADIUS;

/**
 * Jauge circulaire (SVG) : un anneau rempli à `percent` %, la valeur au centre.
 * L'état n'est jamais porté par la couleur seule : `status` ajoute une icône
 * et un libellé sous la jauge.
 */
@Component({
  selector: 'app-ring-gauge',
  imports: [MatIconModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: { '[class]': "'tone-' + tone()" },
  template: `
    <div class="ring">
      <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false">
        <circle class="track" cx="60" cy="60" r="50" />
        @if (dash(); as dash) {
          <circle
            class="fill"
            cx="60"
            cy="60"
            r="50"
            transform="rotate(-90 60 60)"
            [attr.stroke-dasharray]="dash"
          />
        }
      </svg>
      <span class="center">
        <strong>{{ display() }}</strong>
        @if (unit()) {
          <small>{{ unit() }}</small>
        }
      </span>
    </div>
    <span class="label">{{ label() }}</span>
    @if (status(); as status) {
      <span class="status"
        ><mat-icon>{{ status.icon }}</mat-icon
        >{{ status.text }}</span
      >
    }
  `,
  styles: `
    :host {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 6px;
      text-align: center;
      --fill: #e0508a;
      --track: var(--kisoa-pink-100);
    }
    :host(.tone-ok) {
      --fill: var(--kisoa-success-accent);
      --track: var(--kisoa-success-bg);
    }
    :host(.tone-warning) {
      --fill: var(--kisoa-warning-accent);
      --track: var(--kisoa-warning-bg);
    }
    :host(.tone-danger) {
      --fill: var(--kisoa-danger-accent);
      --track: var(--kisoa-danger-bg);
    }
    :host(.tone-neutral) {
      --fill: var(--kisoa-neutral-accent);
      --track: var(--kisoa-neutral-bg);
    }
    .ring {
      position: relative;
      width: 112px;
      aspect-ratio: 1;
    }
    svg {
      display: block;
      width: 100%;
      height: 100%;
    }
    circle {
      fill: none;
      stroke-width: 11;
    }
    .track {
      stroke: var(--track);
    }
    .fill {
      stroke: var(--fill);
      stroke-linecap: round;
      animation: ring-in 900ms var(--kisoa-ease-out) both;
    }
    .center {
      position: absolute;
      inset: 0;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      line-height: 1.1;
    }
    strong {
      font-size: 22px;
      font-weight: 800;
      color: var(--kisoa-plum-900);
      font-variant-numeric: tabular-nums;
    }
    small {
      font-size: 12px;
      color: var(--mat-sys-on-surface-variant);
    }
    .label {
      font-size: 13px;
      font-weight: 600;
      color: var(--kisoa-plum-700);
    }
    .status {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      font-size: 12px;
      color: var(--mat-sys-on-surface-variant);

      mat-icon {
        width: 16px;
        height: 16px;
        font-size: 16px;
        color: var(--fill);
      }
    }
    @keyframes ring-in {
      from {
        stroke-dasharray: 0 315; /* anneau vide : 2π × 50 ≈ 314,16 */
      }
    }
  `,
})
export class RingGauge {
  /** Remplissage de l'anneau, de 0 à 100 ; null : anneau vide (valeur sans échelle). */
  readonly percent = input<number | null>(null);
  readonly display = input.required<string>();
  readonly unit = input('');
  readonly label = input.required<string>();
  readonly tone = input<GaugeTone>('brand');
  readonly status = input<{ icon: string; text: string } | null>(null);

  protected readonly dash = computed(() => {
    const percent = this.percent();

    if (percent === null) {
      return null;
    }

    const length = (Math.min(Math.max(percent, 0), 100) / 100) * CIRCUMFERENCE;

    return `${length} ${CIRCUMFERENCE}`;
  });
}
