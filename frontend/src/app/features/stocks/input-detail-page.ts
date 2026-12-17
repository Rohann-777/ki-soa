import { DatePipe, DecimalPipe, SlicePipe } from '@angular/common';
import { HttpClient, httpResource } from '@angular/common/http';
import { Component, computed, inject, input, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatIconModule } from '@angular/material/icon';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTableModule } from '@angular/material/table';
import { MatTooltipModule } from '@angular/material/tooltip';
import { RouterLink } from '@angular/router';
import { Input, LedgerReport, Paginated, StockMovement } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { AriaryPipe } from '../../shared/ariary-pipe';
import { InputFormDialog } from './input-form-dialog';
import { MovementDialog } from './movement-dialog';
import { SealChain } from './seal-chain';

@Component({
  selector: 'app-input-detail-page',
  imports: [
    AriaryPipe,
    DatePipe,
    DecimalPipe,
    SlicePipe,
    RouterLink,
    MatButtonModule,
    MatCardModule,
    MatIconModule,
    MatPaginatorModule,
    MatProgressBarModule,
    MatTableModule,
    MatTooltipModule,
    SealChain,
  ],
  templateUrl: './input-detail-page.html',
  styleUrl: './input-detail-page.scss',
})
export class InputDetailPage {
  readonly id = input.required<string>();

  private readonly http = inject(HttpClient);
  private readonly dialog = inject(MatDialog);
  private readonly notifier = inject(Notifier);

  protected readonly inputResource = httpResource<{ data: Input }>(
    () => `/api/inputs/${this.id()}`,
  );
  protected readonly item = computed(() => this.inputResource.value()?.data);

  protected readonly page = signal(1);
  protected readonly movementsResource = httpResource<Paginated<StockMovement>>(() => ({
    url: `/api/inputs/${this.id()}/movements`,
    params: { page: this.page() },
  }));
  protected readonly movements = computed(() => this.movementsResource.value()?.data ?? []);
  protected readonly meta = computed(() => this.movementsResource.value()?.meta);

  protected readonly ledger = signal<LedgerReport | null>(null);
  protected readonly verifying = signal(false);

  protected readonly columns = [
    'moved_at',
    'type',
    'quantity',
    'balance',
    'batch',
    'reason',
    'user',
    'seal',
  ];

  /** Vérification cryptographique du journal (GET /api/inputs/{id}/ledger). */
  protected verify(): void {
    this.verifying.set(true);
    this.http.get<{ data: LedgerReport }>(`/api/inputs/${this.id()}/ledger`).subscribe({
      next: ({ data }) => {
        this.verifying.set(false);
        this.ledger.set(data);
      },
      error: () => this.verifying.set(false),
    });
  }

  protected recordMovement(): void {
    this.dialog
      .open(MovementDialog, { data: this.item(), width: '560px' })
      .afterClosed()
      .subscribe((movement?: StockMovement) => {
        if (movement) {
          this.notifier.success(
            `${movement.type.label} enregistrée : stock ${Number(movement.stock_after).toLocaleString('fr-FR')}.`,
          );
          this.ledger.set(null);
          this.page.set(1);
          this.inputResource.reload();
          this.movementsResource.reload();
        }
      });
  }

  protected edit(): void {
    this.dialog
      .open(InputFormDialog, { data: this.item(), width: '640px' })
      .afterClosed()
      .subscribe((saved?: Input) => {
        if (saved) {
          this.notifier.success('Fiche mise à jour.');
          this.inputResource.reload();
        }
      });
  }

  protected onPage(event: PageEvent): void {
    this.page.set(event.pageIndex + 1);
  }

  protected isNegative(value: string): boolean {
    return value.startsWith('-');
  }
}
