import { DatePipe } from '@angular/common';
import { HttpClient, httpResource } from '@angular/common/http';
import { Component, computed, inject, input, output, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatDialog } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { MatTableModule } from '@angular/material/table';
import { MatTooltipModule } from '@angular/material/tooltip';
import { debounceTime } from 'rxjs';
import { FinanceEntry, Paginated } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { OptionsService } from '../../core/options-service';
import { AriaryPipe } from '../../shared/ariary-pipe';
import { confirmAction } from '../../shared/confirm-dialog';
import { cleanParams } from '../../shared/forms';
import { FinanceEntryDialog } from './finance-entry-dialog';

const ORIGINS: Record<string, string> = {
  manual: 'Saisie manuelle',
  purchase: "Achat d'intrant",
  activity: 'Activité',
  sale: "Vente d'animaux",
};

/**
 * Liste des dépenses ou des recettes sur la période choisie.
 * Les écritures générées (achat, activité, vente) sont en lecture seule :
 * elles se corrigent à leur source.
 */
@Component({
  selector: 'app-finance-entries',
  imports: [
    AriaryPipe,
    DatePipe,
    ReactiveFormsModule,
    MatButtonModule,
    MatFormFieldModule,
    MatIconModule,
    MatInputModule,
    MatPaginatorModule,
    MatProgressBarModule,
    MatSelectModule,
    MatTableModule,
    MatTooltipModule,
  ],
  template: `
    <div class="filters toolbar">
      <mat-form-field subscriptSizing="dynamic">
        <mat-label>Catégorie</mat-label>
        <mat-select [value]="category()" (valueChange)="category.set($event); page.set(1)">
          <mat-option value="">Toutes</mat-option>
          @for (c of categories(); track c.value) {
            <mat-option [value]="c.value">{{ c.label }}</mat-option>
          }
        </mat-select>
      </mat-form-field>
      <mat-form-field subscriptSizing="dynamic">
        <mat-label>Origine</mat-label>
        <mat-select [value]="origin()" (valueChange)="origin.set($event); page.set(1)">
          <mat-option value="">Toutes</mat-option>
          @for (o of originOptions(); track o) {
            <mat-option [value]="o">{{ origins[o] }}</mat-option>
          }
        </mat-select>
      </mat-form-field>
      <mat-form-field subscriptSizing="dynamic">
        <mat-label>Rechercher</mat-label>
        <input matInput [formControl]="search" (input)="page.set(1)" />
        <mat-icon matSuffix>search</mat-icon>
      </mat-form-field>
      <span class="spacer"></span>
      <button mat-flat-button (click)="open(null)">
        <mat-icon>add</mat-icon>
        {{ kind() === 'expenses' ? 'Nouvelle dépense' : 'Nouvelle recette' }}
      </button>
    </div>

    @if (resource.isLoading()) {
      <mat-progress-bar mode="indeterminate" />
    }

    <div class="table-wrapper">
      <table mat-table [dataSource]="entries()" class="full">
        <ng-container matColumnDef="date">
          <th mat-header-cell *matHeaderCellDef>Date</th>
          <td mat-cell *matCellDef="let e">
            {{ e.spent_on ?? e.received_on | date: 'dd/MM/yyyy' }}
          </td>
        </ng-container>
        <ng-container matColumnDef="label">
          <th mat-header-cell *matHeaderCellDef>Libellé</th>
          <td mat-cell *matCellDef="let e">{{ e.label }}</td>
        </ng-container>
        <ng-container matColumnDef="category">
          <th mat-header-cell *matHeaderCellDef>Catégorie</th>
          <td mat-cell *matCellDef="let e">{{ e.category.label }}</td>
        </ng-container>
        <ng-container matColumnDef="origin">
          <th mat-header-cell *matHeaderCellDef>Origine</th>
          <td mat-cell *matCellDef="let e">
            <span class="tag">{{ origins[e.origin] }}</span>
          </td>
        </ng-container>
        <ng-container matColumnDef="batch">
          <th mat-header-cell *matHeaderCellDef>Lot</th>
          <td mat-cell *matCellDef="let e">{{ e.batch?.code }}</td>
        </ng-container>
        <ng-container matColumnDef="amount">
          <th mat-header-cell *matHeaderCellDef class="num">Montant</th>
          <td mat-cell *matCellDef="let e" class="num">
            <strong>{{ e.amount | ariary }}</strong>
          </td>
        </ng-container>
        <ng-container matColumnDef="actions">
          <th mat-header-cell *matHeaderCellDef></th>
          <td mat-cell *matCellDef="let e" class="num">
            @if (e.can.update) {
              <button mat-icon-button matTooltip="Modifier" (click)="open(e)">
                <mat-icon>edit</mat-icon>
              </button>
              <button mat-icon-button matTooltip="Supprimer" (click)="remove(e)">
                <mat-icon>delete</mat-icon>
              </button>
            } @else {
              <mat-icon class="muted" matTooltip="Écriture générée : modifiez l'opération d'origine"
                >lock</mat-icon
              >
            }
          </td>
        </ng-container>
        <tr mat-header-row *matHeaderRowDef="columns"></tr>
        <tr mat-row *matRowDef="let row; columns: columns"></tr>
        <tr class="mat-row" *matNoDataRow>
          <td class="mat-cell muted" [attr.colspan]="columns.length">
            Aucune écriture sur cette période.
          </td>
        </tr>
      </table>
    </div>

    @if (meta(); as m) {
      <mat-paginator
        [length]="m.total"
        [pageSize]="m.per_page"
        [pageIndex]="m.current_page - 1"
        [hidePageSize]="true"
        (page)="onPage($event)"
      />
    }
  `,
  styles: `
    .toolbar {
      padding: 16px 0 8px;
    }
    .spacer {
      flex: 1;
    }
  `,
})
export class FinanceEntries {
  readonly kind = input.required<'expenses' | 'revenues'>();
  readonly from = input<string>('');
  readonly to = input<string>('');
  /** Prévient la page qu'une écriture a changé (pour recalculer le résumé). */
  readonly changed = output<void>();

  private readonly http = inject(HttpClient);
  private readonly dialog = inject(MatDialog);
  private readonly notifier = inject(Notifier);
  private readonly options = inject(OptionsService);
  protected readonly origins = ORIGINS;

  protected readonly category = signal('');
  protected readonly origin = signal('');
  protected readonly search = new FormControl('', { nonNullable: true });
  private readonly searchTerm = toSignal(this.search.valueChanges.pipe(debounceTime(300)), {
    initialValue: '',
  });
  protected readonly page = signal(1);

  protected readonly resource = httpResource<Paginated<FinanceEntry>>(() => ({
    url: `/api/${this.kind()}`,
    params: cleanParams({
      from: this.from(),
      to: this.to(),
      category: this.category(),
      origin: this.origin(),
      search: this.searchTerm(),
      page: this.page(),
    }),
  }));
  protected readonly entries = computed(() => this.resource.value()?.data ?? []);
  protected readonly meta = computed(() => this.resource.value()?.meta);
  protected readonly categories = computed(() =>
    this.options.list(this.kind() === 'expenses' ? 'expense_categories' : 'revenue_categories'),
  );
  protected readonly originOptions = computed(() =>
    this.kind() === 'expenses' ? ['manual', 'purchase', 'activity'] : ['manual', 'sale'],
  );
  protected readonly columns = [
    'date',
    'label',
    'category',
    'origin',
    'batch',
    'amount',
    'actions',
  ];

  protected onPage(event: PageEvent): void {
    this.page.set(event.pageIndex + 1);
  }

  protected open(entry: FinanceEntry | null): void {
    this.dialog
      .open(FinanceEntryDialog, { data: { kind: this.kind(), entry }, width: '600px' })
      .afterClosed()
      .subscribe((saved?: FinanceEntry) => {
        if (saved) {
          this.notifier.success('Écriture enregistrée.');
          this.resource.reload();
          this.changed.emit();
        }
      });
  }

  protected remove(entry: FinanceEntry): void {
    confirmAction(this.dialog, {
      title: "Supprimer l'écriture",
      message: `« ${entry.label} »`,
      confirm: 'Supprimer',
      danger: true,
    }).subscribe((ok) => {
      if (ok) {
        this.http.delete(`/api/${this.kind()}/${entry.id}`).subscribe(() => {
          this.resource.reload();
          this.changed.emit();
        });
      }
    });
  }
}
