import { DatePipe } from '@angular/common';
import { httpResource } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { FormControl, ReactiveFormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { MatTableModule } from '@angular/material/table';
import { Router, RouterLink } from '@angular/router';
import { debounceTime } from 'rxjs';
import { AuthService } from '../../core/auth/auth-service';
import { Batch, Building, Paginated } from '../../core/models';
import { OptionsService } from '../../core/options-service';
import { Notifier } from '../../core/notifier';
import { cleanParams } from '../../shared/forms';
import { BatchFormDialog } from './batch-form-dialog';

@Component({
  selector: 'app-batches-page',
  imports: [
    DatePipe,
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
    MatTableModule,
  ],
  templateUrl: './batches-page.html',
})
export class BatchesPage {
  protected readonly auth = inject(AuthService);
  protected readonly options = inject(OptionsService);
  private readonly dialog = inject(MatDialog);
  private readonly router = inject(Router);
  private readonly notifier = inject(Notifier);

  // Filtres : chaque changement relance automatiquement la requête.
  protected readonly status = signal<string>('active');
  protected readonly buildingId = signal<number | null>(null);
  protected readonly search = new FormControl('', { nonNullable: true });
  private readonly searchTerm = toSignal(this.search.valueChanges.pipe(debounceTime(300)), {
    initialValue: '',
  });
  protected readonly page = signal(1);

  protected readonly resource = httpResource<Paginated<Batch>>(() => ({
    url: '/api/batches',
    params: cleanParams({
      status: this.status(),
      building_id: this.buildingId(),
      search: this.searchTerm(),
      page: this.page(),
    }),
  }));
  protected readonly batches = computed(() => this.resource.value()?.data ?? []);
  protected readonly meta = computed(() => this.resource.value()?.meta);

  private readonly buildingsResource = httpResource<Paginated<Building>>(() => ({
    url: '/api/buildings',
    params: { per_page: 100 },
  }));
  protected readonly buildings = computed(() => this.buildingsResource.value()?.data ?? []);

  protected readonly columns = [
    'code',
    'status',
    'building',
    'production',
    'started_on',
    'headcount',
    'duration',
  ];

  protected setFilter(apply: () => void): void {
    apply();
    this.page.set(1);
  }

  protected onPage(event: PageEvent): void {
    this.page.set(event.pageIndex + 1);
  }

  protected create(): void {
    this.dialog
      .open(BatchFormDialog, { width: '640px' })
      .afterClosed()
      .subscribe((batch?: Batch) => {
        if (batch) {
          this.notifier.success(`Lot ${batch.code} créé.`);
          this.router.navigate(['/batches', batch.id]);
        }
      });
  }
}
