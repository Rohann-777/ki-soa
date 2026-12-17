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
import { debounceTime } from 'rxjs';
import { Farm, Paginated, User } from '../../core/models';
import { Notifier } from '../../core/notifier';
import { OptionsService } from '../../core/options-service';
import { cleanParams } from '../../shared/forms';
import { UserFormDialog } from './user-form-dialog';

/** Comptes et rôles. Pas de suppression : un compte se désactive (jetons révoqués). */
@Component({
  selector: 'app-admin-users-page',
  imports: [
    ReactiveFormsModule,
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
  template: `
    <header class="page-header">
      <span class="page-icon"><mat-icon>manage_accounts</mat-icon></span>
      <div>
        <h1>Comptes et rôles</h1>
        <p class="subtitle">Administrateurs, responsables d'exploitation et techniciens</p>
      </div>
      <button mat-flat-button (click)="open(null)">
        <mat-icon>person_add</mat-icon> Nouveau compte
      </button>
    </header>

    <mat-card appearance="outlined">
      <mat-card-content>
        <div class="filters">
          <mat-form-field subscriptSizing="dynamic">
            <mat-label>Rechercher</mat-label>
            <input
              matInput
              [formControl]="search"
              (input)="page.set(1)"
              placeholder="nom ou e-mail"
            />
            <mat-icon matSuffix>search</mat-icon>
          </mat-form-field>
          <mat-form-field subscriptSizing="dynamic">
            <mat-label>Exploitation</mat-label>
            <mat-select [value]="farmId()" (valueChange)="farmId.set($event); page.set(1)">
              <mat-option [value]="null">Toutes</mat-option>
              @for (f of farms(); track f.id) {
                <mat-option [value]="f.id">{{ f.name }}</mat-option>
              }
            </mat-select>
          </mat-form-field>
          <mat-form-field subscriptSizing="dynamic">
            <mat-label>Rôle</mat-label>
            <mat-select [value]="role()" (valueChange)="role.set($event); page.set(1)">
              <mat-option value="">Tous</mat-option>
              @for (r of options.list('user_roles'); track r.value) {
                <mat-option [value]="r.value">{{ r.label }}</mat-option>
              }
            </mat-select>
          </mat-form-field>
        </div>
      </mat-card-content>
      @if (resource.isLoading()) {
        <mat-progress-bar mode="indeterminate" />
      }
      <div class="table-wrapper">
        <table mat-table [dataSource]="users()" class="full">
          <ng-container matColumnDef="name">
            <th mat-header-cell *matHeaderCellDef>Nom</th>
            <td mat-cell *matCellDef="let u">
              <strong>{{ u.name }}</strong><br /><span class="muted">{{ u.email }}</span>
            </td>
          </ng-container>
          <ng-container matColumnDef="role">
            <th mat-header-cell *matHeaderCellDef>Rôle</th>
            <td mat-cell *matCellDef="let u">{{ u.role.label }}</td>
          </ng-container>
          <ng-container matColumnDef="farm">
            <th mat-header-cell *matHeaderCellDef>Exploitation</th>
            <td mat-cell *matCellDef="let u">{{ u.farm?.name ?? '— (plateforme)' }}</td>
          </ng-container>
          <ng-container matColumnDef="phone">
            <th mat-header-cell *matHeaderCellDef>Téléphone</th>
            <td mat-cell *matCellDef="let u">{{ u.phone }}</td>
          </ng-container>
          <ng-container matColumnDef="status">
            <th mat-header-cell *matHeaderCellDef>Statut</th>
            <td mat-cell *matCellDef="let u">
              <span class="tag" [class.active]="u.is_active" [class.cancelled]="!u.is_active">{{
                u.is_active ? 'Actif' : 'Désactivé'
              }}</span>
            </td>
          </ng-container>
          <ng-container matColumnDef="actions">
            <th mat-header-cell *matHeaderCellDef></th>
            <td mat-cell *matCellDef="let u" class="num">
              <button mat-icon-button (click)="open(u)" aria-label="Modifier">
                <mat-icon>edit</mat-icon>
              </button>
            </td>
          </ng-container>
          <tr mat-header-row *matHeaderRowDef="columns"></tr>
          <tr mat-row *matRowDef="let row; columns: columns"></tr>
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
export class AdminUsersPage {
  private readonly dialog = inject(MatDialog);
  private readonly notifier = inject(Notifier);
  protected readonly options = inject(OptionsService);

  protected readonly farmId = signal<number | null>(null);
  protected readonly role = signal('');
  protected readonly search = new FormControl('', { nonNullable: true });
  private readonly searchTerm = toSignal(this.search.valueChanges.pipe(debounceTime(300)), {
    initialValue: '',
  });
  protected readonly page = signal(1);

  protected readonly resource = httpResource<Paginated<User>>(() => ({
    url: '/api/admin/users',
    params: cleanParams({
      farm_id: this.farmId(),
      role: this.role(),
      search: this.searchTerm(),
      page: this.page(),
    }),
  }));
  protected readonly users = computed(() => this.resource.value()?.data ?? []);
  protected readonly meta = computed(() => this.resource.value()?.meta);

  private readonly farmsResource = httpResource<Paginated<Farm>>(() => '/api/admin/farms');
  protected readonly farms = computed(() => this.farmsResource.value()?.data ?? []);

  protected readonly columns = ['name', 'role', 'farm', 'phone', 'status', 'actions'];

  protected onPage(event: PageEvent): void {
    this.page.set(event.pageIndex + 1);
  }

  protected open(user: User | null): void {
    this.dialog
      .open(UserFormDialog, { data: user, width: '640px' })
      .afterClosed()
      .subscribe((saved?: User) => {
        if (saved) {
          this.notifier.success(`Compte de ${saved.name} enregistré.`);
          this.resource.reload();
        }
      });
  }
}
