import { BreakpointObserver, Breakpoints } from '@angular/cdk/layout';
import { DatePipe } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { MatButtonModule } from '@angular/material/button';
import { MatDividerModule } from '@angular/material/divider';
import { MatIconModule } from '@angular/material/icon';
import { MatMenuModule } from '@angular/material/menu';
import { MatSidenavModule } from '@angular/material/sidenav';
import { MatTooltipModule } from '@angular/material/tooltip';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { map } from 'rxjs';
import { AuthService } from '../core/auth/auth-service';
import { Role } from '../core/models';
import { BrandLogo } from '../shared/brand-logo';
import { OUTLINE_FIELDS } from '../shared/forms';
import { NotificationBell } from './notification-bell';

interface NavItem {
  path: string;
  icon: string;
  label: string;
  roles: Role[];
  /** Lien actif seulement sur cette URL exacte (pas sur ses sous-pages). */
  exact?: boolean;
}

interface NavGroup {
  label: string;
  items: NavItem[];
}

const FARM_ROLES: Role[] = ['manager', 'technician'];

/**
 * Menu de navigation, regroupé par domaine. Un lien masqué n'est qu'un
 * confort : l'API refuse de toute façon une action non autorisée.
 */
const NAV: NavGroup[] = [
  {
    label: 'Pilotage',
    items: [
      { path: '/dashboard', icon: 'space_dashboard', label: 'Tableau de bord', roles: FARM_ROLES },
    ],
  },
  {
    label: 'Élevage',
    items: [
      { path: '/batches', icon: 'savings', label: 'Lots', roles: FARM_ROLES },
      { path: '/activities', icon: 'assignment', label: 'Activités', roles: FARM_ROLES },
      { path: '/buildings', icon: 'warehouse', label: 'Bâtiments', roles: FARM_ROLES },
    ],
  },
  {
    label: 'Aliments',
    items: [
      { path: '/feeding', icon: 'restaurant', label: 'Alimentation', roles: FARM_ROLES },
      { path: '/stocks', icon: 'inventory_2', label: 'Stocks', roles: FARM_ROLES },
      {
        path: '/forecasts',
        icon: 'event_upcoming',
        label: 'Prévisions de rupture',
        roles: FARM_ROLES,
      },
    ],
  },
  {
    label: 'Gestion',
    items: [{ path: '/finance', icon: 'payments', label: 'Finances', roles: ['manager'] }],
  },
  {
    label: 'Administration',
    items: [
      {
        path: '/admin',
        icon: 'admin_panel_settings',
        label: "Vue d'ensemble",
        roles: ['admin'],
        exact: true,
      },
      { path: '/admin/farms', icon: 'agriculture', label: 'Exploitations', roles: ['admin'] },
      {
        path: '/admin/users',
        icon: 'manage_accounts',
        label: 'Comptes et rôles',
        roles: ['admin'],
      },
    ],
  },
];

/** Préférence "menu replié", mémorisée par navigateur. */
const COLLAPSED_KEY = 'kisoa.sidenav.collapsed';

function readCollapsed(): boolean {
  try {
    return localStorage.getItem(COLLAPSED_KEY) === 'true';
  } catch {
    return false;
  }
}

@Component({
  selector: 'app-shell',
  imports: [
    DatePipe,
    RouterOutlet,
    RouterLink,
    RouterLinkActive,
    MatButtonModule,
    MatDividerModule,
    MatIconModule,
    MatMenuModule,
    MatSidenavModule,
    MatTooltipModule,
    BrandLogo,
    NotificationBell,
  ],
  // Champs de saisie "contour" sur tous les écrans (les fenêtres le déclarent elles-mêmes).
  providers: [OUTLINE_FIELDS],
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

  private readonly collapsedPreference = signal(readCollapsed());
  /** Menu réduit aux icônes (jamais sur petit écran, où il se superpose). */
  protected readonly collapsed = computed(() => this.collapsedPreference() && !this.isHandset());

  protected readonly navGroups = computed(() => {
    const role = this.auth.role();

    return NAV.map((group) => ({
      label: group.label,
      items: group.items.filter((item) => role !== null && item.roles.includes(role)),
    })).filter((group) => group.items.length > 0);
  });

  protected readonly today = new Date();
  protected readonly greeting =
    this.today.getHours() >= 18 || this.today.getHours() < 5 ? 'Bonsoir' : 'Bonjour';

  protected readonly firstName = computed(() => this.auth.user()?.name.split(' ')[0] ?? '');
  protected readonly initials = computed(() =>
    (this.auth.user()?.name ?? '')
      .split(' ')
      .filter(Boolean)
      .slice(0, 2)
      .map((part) => part[0].toUpperCase())
      .join(''),
  );
  protected readonly farmName = computed(() => this.auth.user()?.farm?.name ?? "Plateforme Ki'soa");

  protected toggleCollapsed(): void {
    const next = !this.collapsedPreference();
    this.collapsedPreference.set(next);

    try {
      localStorage.setItem(COLLAPSED_KEY, String(next));
    } catch {
      // Stockage indisponible (navigation privée) : la préférence vaut pour la session.
    }
  }
}
