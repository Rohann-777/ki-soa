import { DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { Dashboard } from '../../core/models';

/** Frise des dernières activités : une pastille par activité, reliées par un trait. */
@Component({
  selector: 'app-activity-timeline',
  imports: [DatePipe],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ol class="timeline">
      @for (activity of activities(); track activity.id) {
        <li>
          <span class="dot" aria-hidden="true"></span>
          <div class="body">
            <div class="head">
              <strong>{{ activity.type }}</strong>
              <time [attr.datetime]="activity.performed_at">
                {{ activity.performed_at | date: 'dd/MM · HH:mm' }}
              </time>
            </div>
            @if (activity.description) {
              <p>{{ activity.description }}</p>
            }
            <span class="meta">
              <span class="batch">{{ activity.batch }}</span>
              par {{ activity.user }}
            </span>
          </div>
        </li>
      } @empty {
        <li class="empty">Aucune activité enregistrée.</li>
      }
    </ol>
  `,
  styles: `
    .timeline {
      margin: 0;
      padding: 0;
      list-style: none;
    }
    li {
      position: relative;
      display: flex;
      gap: 14px;
      padding-bottom: 18px;
    }
    li:not(:last-child)::before {
      content: '';
      position: absolute;
      top: 20px;
      bottom: 0;
      left: 7px;
      width: 2px;
      border-radius: 1px;
      background: var(--kisoa-pink-100);
    }
    .dot {
      flex: none;
      box-sizing: border-box;
      width: 16px;
      height: 16px;
      margin-top: 2px;
      border: 4px solid var(--kisoa-pink-400);
      border-radius: 50%;
      background: #ffffff;
    }
    .body {
      flex: 1;
      min-width: 0;
    }
    .head {
      display: flex;
      justify-content: space-between;
      gap: 8px;

      strong {
        font-size: 14px;
        color: var(--kisoa-plum-900);
      }
      time {
        font-size: 12px;
        color: var(--mat-sys-on-surface-variant);
        white-space: nowrap;
      }
    }
    p {
      margin: 2px 0 6px;
      font-size: 13px;
      color: var(--kisoa-plum-700);
    }
    .meta {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 12px;
      color: var(--mat-sys-on-surface-variant);
    }
    .batch {
      padding: 1px 8px;
      border-radius: 999px;
      background: var(--kisoa-pink-50);
      color: var(--kisoa-pink-800);
      font-weight: 600;
    }
    .empty {
      color: var(--mat-sys-on-surface-variant);
    }
  `,
})
export class ActivityTimeline {
  readonly activities = input.required<Dashboard['recent_activities']>();
}
