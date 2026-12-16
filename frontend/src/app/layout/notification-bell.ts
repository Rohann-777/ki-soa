import { DatePipe } from '@angular/common';
import { HttpClient, httpResource } from '@angular/common/http';
import { Component, DestroyRef, computed, inject } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { MatBadgeModule } from '@angular/material/badge';
import { MatButtonModule } from '@angular/material/button';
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
  imports: [DatePipe, MatBadgeModule, MatButtonModule, MatIconModule, MatMenuModule],
  template: `
    <button
      mat-icon-button
      class="bell"
      [class.ringing]="unread() > 0"
      [matMenuTriggerFor]="menu"
      [matBadge]="unread() || null"
      matBadgeColor="warn"
      [attr.aria-label]="unread() + ' notification(s) non lue(s)'"
    >
      <mat-icon>notifications</mat-icon>
    </button>

    <mat-menu #menu="matMenu" xPosition="before" class="wide-menu">
      <div class="header" (click)="$event.stopPropagation()">
        <div>
          <strong>Notifications</strong>
          <small>{{ unread() ? unread() + ' non lue(s)' : 'Tout est lu' }}</small>
        </div>
        @if (unread()) {
          <button mat-button (click)="markAllAsRead()">Tout marquer comme lu</button>
        }
      </div>

      @for (notification of items(); track notification.id) {
        <button
          mat-menu-item
          class="item"
          [class.unread]="!notification.read_at"
          (click)="markAsRead(notification)"
        >
          <span class="item-icon" [class.danger]="notification.type === 'ledger_tampered'">
            <mat-icon>
              {{ notification.type === 'ledger_tampered' ? 'gpp_bad' : 'inventory_2' }}
            </mat-icon>
          </span>
          <span class="text">
            <span>{{ notification.data.message }}</span>
            <small>{{ notification.created_at | date: 'dd/MM/yyyy HH:mm' }}</small>
          </span>
        </button>
      } @empty {
        <p class="empty">
          <mat-icon>notifications_off</mat-icon>
          Aucune notification.
        </p>
      }
    </mat-menu>
  `,
  styles: `
    .bell {
      background: #ffffff;
      border: 1px solid var(--kisoa-pink-100);
    }
    .ringing mat-icon {
      animation: ring 2.4s ease-in-out infinite;
      transform-origin: 50% 10%;
    }
    @keyframes ring {
      0%,
      84%,
      100% {
        transform: rotate(0);
      }
      88% {
        transform: rotate(14deg);
      }
      92% {
        transform: rotate(-12deg);
      }
      96% {
        transform: rotate(6deg);
      }
    }
    .header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      padding: 8px 8px 10px 16px;

      strong,
      small {
        display: block;
      }
      small {
        font-size: 12px;
        color: var(--mat-sys-on-surface-variant);
      }
    }
    .item {
      height: auto;
      min-height: 64px;
      margin: 2px 8px;
      padding: 8px 10px;
      border-radius: 12px;
      white-space: normal;
    }
    .item.unread {
      background: var(--kisoa-pink-50);
    }
    .item-icon {
      flex: none;
      display: grid;
      place-items: center;
      width: 36px;
      height: 36px;
      margin-right: 12px;
      border-radius: 12px;
      background: var(--kisoa-warning-bg);
      color: var(--kisoa-warning);

      mat-icon {
        margin: 0;
      }
    }
    .item-icon.danger {
      background: var(--kisoa-danger-bg);
      color: var(--kisoa-danger);
    }
    .text {
      display: flex;
      flex-direction: column;
      line-height: 1.35;
    }
    small {
      color: var(--mat-sys-on-surface-variant);
    }
    .empty {
      display: flex;
      align-items: center;
      gap: 8px;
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
