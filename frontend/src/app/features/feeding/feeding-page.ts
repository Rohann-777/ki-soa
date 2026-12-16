import { DatePipe, DecimalPipe } from '@angular/common';
import { HttpClient, HttpErrorResponse, httpResource } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { MatSortModule, Sort } from '@angular/material/sort';
import { MatTableModule } from '@angular/material/table';
import { RouterLink } from '@angular/router';
import { Batch, FeedDistribution, Input, Paginated, Ration } from '../../core/models';
import { Notifier } from '../../core/notifier';
import {
  applyServerErrors,
  cleanParams,
  errorMessage,
  nowForInput,
  toApiDateTime,
} from '../../shared/forms';

/**
 * Module spécialisé "Alimentation" : distribution d'aliment aux lots.
 * Contrainte : le stock ne doit jamais devenir négatif. L'interface prévient,
 * mais c'est le serveur (transaction + verrou) qui garantit la règle.
 */
@Component({
  selector: 'app-feeding-page',
  imports: [
    DatePipe,
    DecimalPipe,
    ReactiveFormsModule,
    RouterLink,
    MatButtonModule,
    MatCardModule,
    MatFormFieldModule,
    MatIconModule,
    MatInputModule,
    MatPaginatorModule,
    MatProgressBarModule,
    MatSelectModule,
    MatSortModule,
    MatTableModule,
  ],
  templateUrl: './feeding-page.html',
  styleUrl: './feeding-page.scss',
})
export class FeedingPage {
  private readonly http = inject(HttpClient);
  private readonly notifier = inject(Notifier);
  protected readonly errorMessage = errorMessage;

  // --- Données de référence -------------------------------------------------
  private readonly batchesResource = httpResource<Paginated<Batch>>(() => ({
    url: '/api/batches',
    params: { status: 'active', per_page: 100 },
  }));
  protected readonly batches = computed(() => this.batchesResource.value()?.data ?? []);

  private readonly feedsResource = httpResource<Paginated<Input>>(() => ({
    url: '/api/inputs',
    params: { category: 'feed', active: 1, per_page: 100 },
  }));
  protected readonly feeds = computed(() => this.feedsResource.value()?.data ?? []);

  // --- Formulaire de distribution ---------------------------------------------
  protected readonly form = inject(FormBuilder).group({
    batch_id: [null as number | null, Validators.required],
    input_id: [null as number | null, Validators.required],
    quantity_kg: [null as number | null, [Validators.required, Validators.min(0.001)]],
    distributed_at: [nowForInput(), Validators.required],
    notes: [''],
  });

  private readonly formValue = toSignal(this.form.valueChanges, {
    initialValue: this.form.getRawValue(),
  });
  protected readonly saving = signal(false);
  protected readonly formError = signal<string | null>(null);

  /** Rations du lot choisi, pour proposer la ration du jour. */
  private readonly rationsResource = httpResource<{ data: Ration[] }>(() => {
    const batchId = this.formValue().batch_id;
    return batchId ? `/api/batches/${batchId}/rations` : undefined;
  });

  protected readonly selectedFeed = computed(() =>
    this.feeds().find((f) => f.id === this.formValue().input_id),
  );

  protected readonly suggestedKg = computed(() => {
    const ration = (this.rationsResource.value()?.data ?? []).find(
      (r) => r.in_effect && r.input.id === this.formValue().input_id,
    );
    return ration ? Number(ration.daily_need_kg) : null;
  });

  protected readonly exceedsStock = computed(() => {
    const feed = this.selectedFeed();
    const quantity = Number(this.formValue().quantity_kg ?? 0);
    return !!feed && quantity > Number(feed.quantity_available);
  });

  // --- Liste des distributions (filtres, tri, pagination) ---------------------
  protected readonly filterBatch = signal<number | null>(null);
  protected readonly filterInput = signal<number | null>(null);
  protected readonly from = signal('');
  protected readonly to = signal('');
  protected readonly sort = signal('-distributed_at');
  protected readonly page = signal(1);

  protected readonly listResource = httpResource<Paginated<FeedDistribution>>(() => ({
    url: '/api/feed-distributions',
    params: cleanParams({
      batch_id: this.filterBatch(),
      input_id: this.filterInput(),
      from: this.from(),
      to: this.to(),
      sort: this.sort(),
      page: this.page(),
    }),
  }));
  protected readonly distributions = computed(() => this.listResource.value()?.data ?? []);
  protected readonly meta = computed(() => this.listResource.value()?.meta);
  protected readonly columns = ['distributed_at', 'batch', 'input', 'quantity_kg', 'user', 'notes'];

  protected useSuggestion(): void {
    this.form.controls.quantity_kg.setValue(this.suggestedKg());
  }

  protected submit(): void {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    const value = this.form.getRawValue();
    this.saving.set(true);
    this.formError.set(null);

    this.http
      .post<{ data: FeedDistribution }>('/api/feed-distributions', {
        ...value,
        distributed_at: toApiDateTime(value.distributed_at),
        notes: value.notes || null,
      })
      .subscribe({
        next: ({ data }) => {
          this.saving.set(false);
          this.notifier.success(
            `${data.quantity_kg} kg distribués au lot ${data.batch.code}. Stock restant : ${Number(data.stock_movement?.stock_after).toLocaleString('fr-FR')} kg.`,
          );
          this.form.patchValue({ quantity_kg: null, notes: '', distributed_at: nowForInput() });
          this.form.markAsUntouched();
          this.feedsResource.reload();
          this.listResource.reload();
        },
        error: (error: HttpErrorResponse) => {
          this.saving.set(false);
          applyServerErrors(this.form, error);
          // Stock insuffisant : message métier renvoyé par le serveur.
          if (error.status === 422 && !error.error?.errors) {
            this.formError.set(error.error?.message);
            this.feedsResource.reload();
          }
        },
      });
  }

  protected setFilter(apply: () => void): void {
    apply();
    this.page.set(1);
  }

  protected onSort(sort: Sort): void {
    const column = sort.active === 'quantity_kg' ? 'quantity_kg' : 'distributed_at';
    this.sort.set(sort.direction === 'asc' ? column : `-${column}`);
    this.page.set(1);
  }

  protected onPage(event: PageEvent): void {
    this.page.set(event.pageIndex + 1);
  }
}
