import { BreakpointObserver, Breakpoints } from '@angular/cdk/layout';
import { Component, computed, inject } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { MatButtonModule } from '@angular/material/button';
import { MatDividerModule } from '@angular/material/divider';
import { MatIconModule } from '@angular/material/icon';
import { MatListModule } from '@angular/material/list';
import { MatMenuModule } from '@angular/material/menu';
import { MatSidenavModule } from '@angular/material/sidenav';
import { MatToolbarModule } from '@angular/material/toolbar';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { map } from 'rxjs';
import { AuthService } from '../core/auth/auth-service';
import { Role } from '../core/models';
import { NotificationBell } from './notification-bell';

interface NavItem {
  path: string;
  icon: string;
  label: string;
  roles: Role[];
  /** Lien actif seulement sur cette URL exacte (pas sur ses sous-pages). */
  exact?: boolean;
}

/**
 * Menu de navigation. Un lien masqué n'est qu'un confort : l'API refuse
 * de toute façon une action non autorisée (Policies côté serveur).
 */
const NAV: NavItem[] = [
  {
    path: '/dashboard',
    icon: 'dashboard',
    label: 'Tableau de bord',
    roles: ['manager', 'technician'],
  },
  { path: '/batches', icon: 'pets', label: 'Lots', roles: ['manager', 'technician'] },
  { path: '/feeding', icon: 'restaurant', label: 'Alimentation', roles: ['manager', 'technician'] },
  { path: '/stocks', icon: 'inventory_2', label: 'Stocks', roles: ['manager', 'technician'] },
  {
    path: '/forecasts',
    icon: 'event_upcoming',
    label: 'Prévisions de rupture',
    roles: ['manager', 'technician'],
  },
  { path: '/activities', icon: 'assignment', label: 'Activités', roles: ['manager', 'technician'] },
  { path: '/buildings', icon: 'warehouse', label: 'Bâtiments', roles: ['manager', 'technician'] },
  { path: '/finance', icon: 'payments', label: 'Finances', roles: ['manager'] },
  {
    path: '/admin',
    icon: 'admin_panel_settings',
    label: "Vue d'ensemble",
    roles: ['admin'],
    exact: true,
  },
  { path: '/admin/farms', icon: 'agriculture', label: 'Exploitations', roles: ['admin'] },
  { path: '/admin/users', icon: 'manage_accounts', label: 'Comptes et rôles', roles: ['admin'] },
];

@Component({
  selector: 'app-shell',
  imports: [
    RouterOutlet,
    RouterLink,
    RouterLinkActive,
    MatButtonModule,
    MatDividerModule,
    MatIconModule,
    MatListModule,
    MatMenuModule,
    MatSidenavModule,
    MatToolbarModule,
    NotificationBell,
  ],
  templateUrl: './shell.html',
  styleUrl: './shell.scss',
})
export class Shell {
  protected readonly auth = inject(AuthService);

  /** Petit écran : menu en surimpression, fermé par défaut. */
  protected readonly isHandset = toSignal(
    inject(BreakpointObserver)
      .observe([Breakpoints.Handset, Breakpoints.TabletPortrait])
      .pipe(map((result) => result.matches)),
    { initialValue: false },
  );

  protected readonly navItems = computed(() => {
    const role = this.auth.role();
    return NAV.filter((item) => role !== null && item.roles.includes(role));
  });
}
