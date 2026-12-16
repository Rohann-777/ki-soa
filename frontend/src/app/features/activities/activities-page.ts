import { DatePipe } from '@angular/common';
import { HttpClient, httpResource } from '@angular/common/http';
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
import { MatSortModule, Sort } from '@angular/material/sort';
import { MatTableModule } from '@angular/material/table';
import { MatTooltipModule } from '@angular/material/tooltip';
import { RouterLink } from '@angular/router';
import { debounceTime } from 'rxjs';
import { Activity, Batch, Building, Paginated, StaffMember } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { OptionsService } from '../../core/options-service';
import { AriaryPipe } from '../../shared/ariary-pipe';
import { confirmAction } from '../../shared/confirm-dialog';
import { cleanParams } from '../../shared/forms';
import { ActivityFormDialog } from './activity-form-dialog';

/**
 * Activités techniques — recherche, filtres (lot, bâtiment, période, type,
 * utilisateur), tri par colonne et pagination, tous traités par l'API.
 */
@Component({
  selector: 'app-activities-page',
  imports: [
    AriaryPipe,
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
    MatSortModule,
    MatTableModule,
    MatTooltipModule,
  ],
  templateUrl: './activities-page.html',
})
export class ActivitiesPage {
  private readonly http = inject(HttpClient);
  private readonly dialog = inject(MatDialog);
  private readonly notifier = inject(Notifier);
  protected readonly options = inject(OptionsService);

  // Filtres (signaux) : la liste se recharge dès que l'un d'eux change.
  protected readonly batchId = signal<number | null>(null);
  protected readonly buildingId = signal<number | null>(null);
  protected readonly type = signal('');
  protected readonly userId = signal<number | null>(null);
  protected readonly from = signal('');
  protected readonly to = signal('');
  protected readonly search = new FormControl('', { nonNullable: true });
  private readonly searchTerm = toSignal(this.search.valueChanges.pipe(debounceTime(300)), {
    initialValue: '',
  });
  protected readonly sort = signal('-performed_at');
  protected readonly page = signal(1);
  protected readonly perPage = signal(15);

  protected readonly resource = httpResource<Paginated<Activity>>(() => ({
    url: '/api/activities',
    params: cleanParams({
      batch_id: this.batchId(),
      building_id: this.buildingId(),
      type: this.type(),
      user_id: this.userId(),
      from: this.from(),
      to: this.to(),
      search: this.searchTerm(),
      sort: this.sort(),
      page: this.page(),
      per_page: this.perPage(),
    }),
  }));
  protected readonly activities = computed(() => this.resource.value()?.data ?? []);
  protected readonly meta = computed(() => this.resource.value()?.meta);

  private readonly batchesResource = httpResource<Paginated<Batch>>(() => ({
    url: '/api/batches',
    params: { per_page: 100 },
  }));
  protected readonly batches = computed(() => this.batchesResource.value()?.data ?? []);
  private readonly buildingsResource = httpResource<Paginated<Building>>(() => ({
    url: '/api/buildings',
    params: { per_page: 100 },
  }));
  protected readonly buildings = computed(() => this.buildingsResource.value()?.data ?? []);
  private readonly staffResource = httpResource<{ data: StaffMember[] }>(() => '/api/staff');
  protected readonly staff = computed(() => this.staffResource.value()?.data ?? []);

  protected readonly columns = [
    'performed_at',
    'type',
    'batch',
    'building',
    'description',
    'user',
    'cost',
    'actions',
  ];

  protected readonly hasFilters = computed(
    () =>
      !!(
        this.batchId() ||
        this.buildingId() ||
        this.type() ||
        this.userId() ||
        this.from() ||
        this.to() ||
        this.searchTerm()
      ),
  );

  protected setFilter(apply: () => void): void {
    apply();
    this.page.set(1);
  }

  protected resetFilters(): void {
    this.batchId.set(null);
    this.buildingId.set(null);
    this.type.set('');
    this.userId.set(null);
    this.from.set('');
    this.to.set('');
    this.search.setValue('');
    this.page.set(1);
  }

  /** Tri serveur : "-colonne" = décroissant (liste blanche côté API). */
  protected onSort(sort: Sort): void {
    this.sort.set(
      !sort.direction
        ? '-performed_at'
        : sort.direction === 'asc'
          ? sort.active
          : `-${sort.active}`,
    );
    this.page.set(1);
  }

  protected onPage(event: PageEvent): void {
    this.perPage.set(event.pageSize);
    this.page.set(event.pageIndex + 1);
  }

  protected open(activity: Activity | null): void {
    this.dialog
      .open(ActivityFormDialog, { data: activity, width: '640px' })
      .afterClosed()
      .subscribe((saved?: Activity) => {
        if (saved) {
          this.notifier.success(activity ? 'Activité corrigée.' : 'Activité enregistrée.');
          this.resource.reload();
        }
      });
  }

  protected remove(activity: Activity): void {
    confirmAction(this.dialog, {
      title: "Supprimer l'activité",
      message: `${activity.type.label} du ${new Date(activity.performed_at).toLocaleDateString('fr-FR')} (lot ${activity.batch.code}). La dépense liée sera aussi supprimée.`,
      confirm: 'Supprimer',
      danger: true,
    }).subscribe((ok) => {
      if (ok) {
        this.http.delete(`/api/activities/${activity.id}`).subscribe(() => {
          this.notifier.success('Activité supprimée.');
          this.resource.reload();
        });
      }
    });
  }
}
