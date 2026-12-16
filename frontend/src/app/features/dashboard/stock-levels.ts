import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { MatIconModule } from '@angular/material/icon';
import { RouterLink } from '@angular/router';
import { Dashboard } from '../../core/models';

type StockItem = Dashboard['stocks']['items'][number];
export type StockTone = 'danger' | 'warning' | 'ok';

/**
 * État d'un stock par rapport à son seuil d'alerte :
 * critique sous le seuil (l'API le signale), bas jusqu'à deux fois le seuil.
 */
export function stockTone(quantity: number, threshold: number, isCritical: boolean): StockTone {
  if (isCritical) {
    return 'danger';
  }

  return threshold > 0 && quantity <= threshold * 2 ? 'warning' : 'ok';
}

const STATUS: Record<StockTone, { icon: string; text: string }> = {
  danger: { icon: 'error', text: 'Critique' },
  warning: { icon: 'warning', text: 'Bas' },
  ok: { icon: 'check_circle', text: 'Suffisant' },
};

/**
 * Jauges de stock : chaque barre est graduée jusqu'à quatre fois le seuil
 * d'alerte (repère vertical), pour comparer les intrants entre eux malgré
 * des unités différentes. Les plus urgents viennent en tête.
 */
@Component({
  selector: 'app-stock-levels',
  imports: [DecimalPipe, MatIconModule, RouterLink],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ul class="levels">
      @for (item of levels(); track item.id) {
        <li [class]="'tone-' + item.tone">
          <div class="head">
            <a [routerLink]="['/stocks', item.id]">{{ item.name }}</a>
            <span class="qty"
              >{{ item.quantity | number: '1.0-1' }} <small>{{ item.unit }}</small></span
            >
          </div>
          <div
            class="meter"
            role="meter"
            aria-valuemin="0"
            [attr.aria-valuemax]="item.scaleMax"
            [attr.aria-valuenow]="item.quantity"
            [attr.aria-label]="item.name"
          >
            <span class="fill" [style.width.%]="item.fillPct"></span>
            @if (item.threshold > 0) {
              <span class="threshold" [style.left.%]="item.thresholdPct"></span>
            }
          </div>
          <div class="foot">
            <span class="status"
              ><mat-icon>{{ item.status.icon }}</mat-icon
              >{{ item.status.text }}</span
            >
            <span
              >{{ item.category }} · seuil {{ item.threshold | number: '1.0-0' }}
              {{ item.unit }}</span
            >
          </div>
        </li>
      } @empty {
        <li class="empty">Aucun intrant suivi.</li>
      }
    </ul>
  `,
  styles: `
    .levels {
      display: flex;
      flex-direction: column;
      gap: 16px;
      margin: 0;
      padding: 0;
      list-style: none;
    }
    li {
      --fill: var(--kisoa-success-accent);
      --track: var(--kisoa-success-bg);
      --ink: var(--kisoa-success);
    }
    li.tone-warning {
      --fill: var(--kisoa-warning-accent);
      --track: var(--kisoa-warning-bg);
      --ink: var(--kisoa-warning);
    }
    li.tone-danger {
      --fill: var(--kisoa-danger-accent);
      --track: var(--kisoa-danger-bg);
      --ink: var(--kisoa-danger);
    }
    .head,
    .foot {
      display: flex;
      justify-content: space-between;
      gap: 12px;
    }
    .head a {
      font-size: 14px;
      font-weight: 600;
      color: var(--kisoa-plum-900);
      text-decoration: none;

      &:hover {
        text-decoration: underline;
      }
    }
    .qty {
      font-weight: 700;
      font-variant-numeric: tabular-nums;
      white-space: nowrap;

      small {
        font-weight: 500;
        color: var(--mat-sys-on-surface-variant);
      }
    }
    .meter {
      position: relative;
      height: 8px;
      margin: 8px 0 6px;
      border-radius: 999px;
      background: var(--track);
    }
    .fill {
      position: absolute;
      inset: 0 auto 0 0;
      border-radius: 999px;
      background: var(--fill);
      transform-origin: left;
      animation: fill-in 800ms var(--kisoa-ease-out) both;
    }
    .threshold {
      position: absolute;
      top: -4px;
      width: 2px;
      height: 16px;
      border-radius: 1px;
      background: var(--kisoa-plum-700);
    }
    .foot {
      font-size: 12px;
      color: var(--mat-sys-on-surface-variant);
    }
    .status {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      font-weight: 600;

      mat-icon {
        width: 16px;
        height: 16px;
        font-size: 16px;
        color: var(--ink);
      }
    }
    .empty {
      color: var(--mat-sys-on-surface-variant);
    }
    @keyframes fill-in {
      from {
        transform: scaleX(0);
      }
    }
  `,
})
export class StockLevels {
  readonly items = input.required<StockItem[]>();

  protected readonly levels = computed(() =>
    this.items()
      .map((item) => {
        const quantity = Number(item.quantity_available);
        const threshold = Number(item.alert_threshold);
        const scaleMax = Math.max(quantity, threshold * 4, 1);
        const tone = stockTone(quantity, threshold, item.is_critical);

        return {
          id: item.id,
          name: item.name,
          unit: item.unit,
          category: item.category,
          quantity,
          threshold,
          scaleMax,
          fillPct: (quantity / scaleMax) * 100,
          thresholdPct: (threshold / scaleMax) * 100,
          tone,
          status: STATUS[tone],
          urgency: threshold > 0 ? quantity / threshold : Number.POSITIVE_INFINITY,
        };
      })
      .sort((a, b) => a.urgency - b.urgency),
  );
}
