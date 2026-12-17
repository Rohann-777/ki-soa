import { DecimalPipe } from '@angular/common';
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
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatTableModule } from '@angular/material/table';
import { Router, RouterLink } from '@angular/router';
import { debounceTime } from 'rxjs';
import { AuthService } from '../../core/auth/auth-service';
import { Input, Paginated } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { OptionsService } from '../../core/options-service';
import { AriaryPipe } from '../../shared/ariary-pipe';
import { cleanParams } from '../../shared/forms';
import { InputFormDialog } from './input-form-dialog';

@Component({
  selector: 'app-stocks-page',
  imports: [
    AriaryPipe,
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
    MatSlideToggleModule,
    MatTableModule,
  ],
  template: `
    <header class="page-header">
      <span class="page-icon"><mat-icon>inventory_2</mat-icon></span>
      <div>
        <h1>Stocks</h1>
        <p class="subtitle">Intrants et journal de stock scellé (HMAC-SHA256)</p>
      </div>
      @if (auth.isManager()) {
        <button mat-flat-button (click)="create()"><mat-icon>add</mat-icon> Nouvel intrant</button>
      }
    </header>

    <mat-card appearance="outlined">
      <mat-card-content>
        <div class="filters">
          <mat-form-field subscriptSizing="dynamic">
            <mat-label>Catégorie</mat-label>
            <mat-select [value]="category()" (valueChange)="category.set($event); page.set(1)">
              <mat-option value="">Toutes</mat-option>
              @for (c of options.list('input_categories'); track c.value) {
                <mat-option [value]="c.value">{{ c.label }}</mat-option>
              }
            </mat-select>
          </mat-form-field>
          <mat-form-field subscriptSizing="dynamic">
            <mat-label>Rechercher</mat-label>
            <input matInput [formControl]="search" (input)="page.set(1)" />
            <mat-icon matSuffix>search</mat-icon>
          </mat-form-field>
          <mat-slide-toggle
            [checked]="criticalOnly()"
            (change)="criticalOnly.set($event.checked); page.set(1)"
          >
            Stocks critiques seulement
          </mat-slide-toggle>
        </div>
      </mat-card-content>

      @if (resource.isLoading()) {
        <mat-progress-bar mode="indeterminate" />
      }

      <div class="table-wrapper">
        <table mat-table [dataSource]="inputs()" class="full">
          <ng-container matColumnDef="name">
            <th mat-header-cell *matHeaderCellDef>Intrant</th>
            <td mat-cell *matCellDef="let i">
              <a [routerLink]="['/stocks', i.id]">{{ i.name }}</a>
              @if (!i.is_active) {
                <span class="tag">inactif</span>
              }
            </td>
          </ng-container>
          <ng-container matColumnDef="category">
            <th mat-header-cell *matHeaderCellDef>Catégorie</th>
            <td mat-cell *matCellDef="let i">{{ i.category.label }}</td>
          </ng-container>
          <ng-container matColumnDef="quantity">
            <th mat-header-cell *matHeaderCellDef class="num">Disponible</th>
            <td mat-cell *matCellDef="let i" class="num" [class.negative]="i.is_critical">
              {{ i.quantity_available | number: '1.0-3' }} {{ i.unit }}
            </td>
          </ng-container>
          <ng-container matColumnDef="threshold">
            <th mat-header-cell *matHeaderCellDef class="num">Seuil</th>
            <td mat-cell *matCellDef="let i" class="num">
              {{ i.alert_threshold | number: '1.0-3' }}
            </td>
          </ng-container>
          <ng-container matColumnDef="status">
            <th mat-header-cell *matHeaderCellDef></th>
            <td mat-cell *matCellDef="let i">
              @if (i.is_critical) {
                <span class="tag critical">critique</span>
              }
            </td>
          </ng-container>
          <ng-container matColumnDef="price">
            <th mat-header-cell *matHeaderCellDef class="num">Prix unitaire</th>
            <td mat-cell *matCellDef="let i" class="num">{{ i.unit_price | ariary }}</td>
          </ng-container>
          <ng-container matColumnDef="value">
            <th mat-header-cell *matHeaderCellDef class="num">Valeur</th>
            <td mat-cell *matCellDef="let i" class="num">{{ i.stock_value | ariary }}</td>
          </ng-container>
          <tr mat-header-row *matHeaderRowDef="columns"></tr>
          <tr mat-row *matRowDef="let row; columns: columns"></tr>
          <tr class="mat-row" *matNoDataRow>
            <td class="mat-cell muted" [attr.colspan]="columns.length">
              Aucun intrant sur cette sélection.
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
    </mat-card>
  `,
})
export class StocksPage {
  protected readonly auth = inject(AuthService);
  protected readonly options = inject(OptionsService);
  private readonly dialog = inject(MatDialog);
  private readonly router = inject(Router);
  private readonly notifier = inject(Notifier);

  protected readonly category = signal('');
  protected readonly criticalOnly = signal(false);
  protected readonly search = new FormControl('', { nonNullable: true });
  private readonly searchTerm = toSignal(this.search.valueChanges.pipe(debounceTime(300)), {
    initialValue: '',
  });
  protected readonly page = signal(1);

  protected readonly resource = httpResource<Paginated<Input>>(() => ({
    url: '/api/inputs',
    params: cleanParams({
      category: this.category(),
      critical: this.criticalOnly() ? 1 : null,
      search: this.searchTerm(),
      page: this.page(),
    }),
  }));
  protected readonly inputs = computed(() => this.resource.value()?.data ?? []);
  protected readonly meta = computed(() => this.resource.value()?.meta);
  protected readonly columns = [
    'name',
    'category',
    'quantity',
    'threshold',
    'status',
    'price',
    'value',
  ];

  protected onPage(event: PageEvent): void {
    this.page.set(event.pageIndex + 1);
  }

  protected create(): void {
    this.dialog
      .open(InputFormDialog, { data: null, width: '640px' })
      .afterClosed()
      .subscribe((input?: Input) => {
        if (input) {
          this.notifier.success(`Intrant « ${input.name} » créé.`);
          this.router.navigate(['/stocks', input.id]);
        }
      });
  }
}
