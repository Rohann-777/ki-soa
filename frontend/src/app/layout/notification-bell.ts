import { DatePipe } from '@angular/common';
import { HttpClient, httpResource } from '@angular/common/http';
import { Component, DestroyRef, computed, inject } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { MatBadgeModule } from '@angular/material/badge';
import { MatButtonModule } from '@angular/material/button';
import { MatDividerModule } from '@angular/material/divider';
import { MatIconModule } from '@angular/material/icon';
import { MatMenuModule } from '@angular/material/menu';
import { interval } from 'rxjs';
import { AppNotification, NotificationList } from '../core/models';

/** Fréquence de rafraîchissement des notifications (canal "database"). */
const REFRESH_MS = 60_000;

/**
 * Cloche des notifications : alertes de stock critique, altération du
 * journal de stock… Rafraîchie toutes les minutes.
 */
@Component({
  selector: 'app-notification-bell',
  imports: [
    DatePipe,
    MatBadgeModule,
    MatButtonModule,
    MatDividerModule,
    MatIconModule,
    MatMenuModule,
  ],
  template: `
    <button
      mat-icon-button
      [matMenuTriggerFor]="menu"
      [matBadge]="unread() || null"
      matBadgeColor="warn"
      [attr.aria-label]="unread() + ' notification(s) non lue(s)'"
    >
      <mat-icon>notifications</mat-icon>
    </button>

    <mat-menu #menu="matMenu" xPosition="before" class="notification-menu">
      <div class="header" (click)="$event.stopPropagation()">
        <strong>Notifications</strong>
        @if (unread()) {
          <button mat-button (click)="markAllAsRead()">Tout marquer comme lu</button>
        }
      </div>
      <mat-divider />

      @for (notification of items(); track notification.id) {
        <button
          mat-menu-item
          class="item"
          [class.unread]="!notification.read_at"
          (click)="markAsRead(notification)"
        >
          <mat-icon [class.danger]="notification.type === 'ledger_tampered'">
            {{ notification.type === 'ledger_tampered' ? 'gpp_bad' : 'inventory_2' }}
          </mat-icon>
          <span class="text">
            <span>{{ notification.data.message }}</span>
            <small>{{ notification.created_at | date: 'dd/MM/yyyy HH:mm' }}</small>
          </span>
        </button>
      } @empty {
        <p class="empty">Aucune notification.</p>
      }
    </mat-menu>
  `,
  styles: `
    .header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 4px 8px 4px 16px;
    }
    .item {
      height: auto;
      min-height: 64px;
      padding-block: 8px;
      white-space: normal;
    }
    .item.unread {
      background: var(--mat-sys-secondary-container);
    }
    .text {
      display: flex;
      flex-direction: column;
      line-height: 1.35;
    }
    small {
      color: var(--mat-sys-on-surface-variant);
    }
    .danger {
      color: var(--mat-sys-error);
    }
    .empty {
      margin: 0;
      padding: 16px;
      color: var(--mat-sys-on-surface-variant);
    }
  `,
})
export class NotificationBell {
  private readonly http = inject(HttpClient);

  /** httpResource : requête déclarative, résultat exposé sous forme de signal. */
  private readonly notifications = httpResource<NotificationList>(() => '/api/notifications');

  protected readonly items = computed(() => this.notifications.value()?.data.slice(0, 10) ?? []);
  protected readonly unread = computed(() => this.notifications.value()?.meta.unread_count ?? 0);

  constructor() {
    interval(REFRESH_MS)
      .pipe(takeUntilDestroyed(inject(DestroyRef)))
      .subscribe(() => this.notifications.reload());
  }

  protected markAsRead(notification: AppNotification): void {
    if (!notification.read_at) {
      this.http
        .post(`/api/notifications/${notification.id}/read`, {})
        .subscribe(() => this.notifications.reload());
    }
  }

  protected markAllAsRead(): void {
    this.http.post('/api/notifications/read-all', {}).subscribe(() => this.notifications.reload());
  }
}
