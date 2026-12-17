import { DecimalPipe, SlicePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { MatIconModule } from '@angular/material/icon';
import { MatTooltipModule } from '@angular/material/tooltip';
import { StockMovement } from '../../core/models';

/** Nombre de mouvements montrés dans la frise. */
const SHOWN = 6;

/**
 * Frise des sceaux du journal de stock : chaque mouvement est un bloc qui
 * porte son sceau HMAC et celui du mouvement précédent. Le maillon entre deux
 * blocs est vert quand le « précédent » d'un bloc est bien le sceau du bloc
 * d'avant. C'est une lecture du chaînage tel qu'enregistré ; seul le serveur,
 * qui détient LEDGER_KEY, peut recalculer les sceaux (bouton « Vérifier »).
 */
@Component({
  selector: 'app-seal-chain',
  imports: [DecimalPipe, SlicePipe, MatIconModule, MatTooltipModule],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ol class="chain">
      @for (block of blocks(); track block.movement.id; let first = $first) {
        @if (!first) {
          <li
            class="link"
            [class.broken]="!block.linked"
            [attr.aria-label]="block.linked ? 'Maillon valide' : 'Maillon rompu'"
            [matTooltip]="
              block.linked
                ? 'Le « précédent » de ce bloc est le sceau du bloc d’avant'
                : 'Chaînage rompu : le « précédent » ne correspond pas'
            "
          >
            <mat-icon>{{ block.linked ? 'link' : 'link_off' }}</mat-icon>
          </li>
        }
        <li class="block">
          <span class="head">
            <span>#{{ block.movement.id }}</span>
            <span>{{ block.movement.type.label }}</span>
          </span>
          <strong>
            {{ block.negative ? '' : '+' }}{{ block.movement.quantity | number: '1.0-3' }}
          </strong>
          <span class="hash" [matTooltip]="block.movement.seal.hash" matTooltipClass="hash-tooltip">
            <mat-icon>lock</mat-icon>{{ block.movement.seal.hash | slice: 0 : 10 }}…
          </span>
          <span class="previous">
            @if (block.genesis) {
              précédent : genèse (64 zéros)
            } @else {
              précédent : {{ block.movement.seal.previous_hash | slice: 0 : 10 }}…
            }
          </span>
        </li>
      }
    </ol>
  `,
  styles: `
    .chain {
      display: flex;
      align-items: center;
      gap: 0;
      margin: 0;
      padding: 4px 2px 10px;
      overflow-x: auto;
      list-style: none;
    }
    .block {
      flex: none;
      display: flex;
      flex-direction: column;
      gap: 4px;
      width: 168px;
      padding: 12px 14px;
      border: 1px solid var(--kisoa-pink-100);
      border-radius: 16px;
      background: linear-gradient(180deg, #ffffff 0%, #fff8fb 100%);
      box-shadow: var(--kisoa-shadow-sm);
    }
    .head {
      display: flex;
      justify-content: space-between;
      gap: 8px;
      font-size: 12px;
      color: var(--mat-sys-on-surface-variant);
    }
    strong {
      font-size: 18px;
      color: var(--kisoa-plum-900);
      font-variant-numeric: tabular-nums;
    }
    .hash,
    .previous {
      font-family: ui-monospace, 'Cascadia Code', Consolas, monospace;
      font-size: 11.5px;
    }
    .hash {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 3px 8px;
      border-radius: 8px;
      background: var(--kisoa-plum-900);
      color: #ffd9e2;

      mat-icon {
        width: 14px;
        height: 14px;
        font-size: 14px;
      }
    }
    .previous {
      color: var(--mat-sys-on-surface-variant);
    }
    .link {
      flex: none;
      display: grid;
      place-items: center;
      width: 44px;
      color: var(--kisoa-success-accent);
    }
    .link.broken {
      color: var(--kisoa-danger);
    }
  `,
})
export class SealChain {
  /** Mouvements du plus récent au plus ancien, comme les renvoie l'API. */
  readonly movements = input.required<StockMovement[]>();

  /** Les derniers mouvements, du plus ancien au plus récent, avec l'état de chaque maillon. */
  protected readonly blocks = computed(() => {
    const ordered = this.movements().slice(0, SHOWN).reverse();

    return ordered.map((movement, index) => ({
      movement,
      negative: Number(movement.quantity) < 0,
      genesis: /^0+$/.test(movement.seal.previous_hash),
      linked: index === 0 || movement.seal.previous_hash === ordered[index - 1].seal.hash,
    }));
  });
}
