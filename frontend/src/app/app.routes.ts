import { inject } from '@angular/core';
import { Routes } from '@angular/router';
import { AuthService } from './core/auth/auth-service';
import { authGuard, guestGuard, roleGuard } from './core/auth/guards';

/**
 * Chaque page est chargée à la demande (loadComponent) : le navigateur ne
 * télécharge que le code des écrans réellement visités.
 */
export const routes: Routes = [
  {
    path: 'login',
    canActivate: [guestGuard],
    title: "Connexion — Ki'soa",
    loadComponent: () => import('./features/auth/login-page').then((m) => m.LoginPage),
  },
  {
    path: '',
    canActivate: [authGuard],
    loadComponent: () => import('./layout/shell').then((m) => m.Shell),
    children: [
      { path: '', pathMatch: 'full', redirectTo: () => inject(AuthService).homeUrl() },
      {
        path: 'dashboard',
        canActivate: [roleGuard('manager', 'technician')],
        title: "Tableau de bord — Ki'soa",
        loadComponent: () =>
          import('./features/dashboard/dashboard-page').then((m) => m.DashboardPage),
      },
      {
        path: 'batches',
        canActivate: [roleGuard('manager', 'technician')],
        title: "Lots — Ki'soa",
        loadComponent: () => import('./features/batches/batches-page').then((m) => m.BatchesPage),
      },
      {
        path: 'batches/:id',
        canActivate: [roleGuard('manager', 'technician')],
        title: "Lot — Ki'soa",
        loadComponent: () =>
          import('./features/batches/batch-detail-page').then((m) => m.BatchDetailPage),
      },
      {
        path: 'feeding',
        canActivate: [roleGuard('manager', 'technician')],
        title: "Alimentation — Ki'soa",
        loadComponent: () => import('./features/feeding/feeding-page').then((m) => m.FeedingPage),
      },
      {
        path: 'stocks',
        canActivate: [roleGuard('manager', 'technician')],
        title: "Stocks — Ki'soa",
        loadComponent: () => import('./features/stocks/stocks-page').then((m) => m.StocksPage),
      },
      {
        path: 'stocks/:id',
        canActivate: [roleGuard('manager', 'technician')],
        title: "Intrant — Ki'soa",
        loadComponent: () =>
          import('./features/stocks/input-detail-page').then((m) => m.InputDetailPage),
      },
      {
        path: 'forecasts',
        canActivate: [roleGuard('manager', 'technician')],
        title: "Prévisions de rupture — Ki'soa",
        loadComponent: () =>
          import('./features/forecasts/forecasts-page').then((m) => m.ForecastsPage),
      },
      {
        path: 'activities',
        canActivate: [roleGuard('manager', 'technician')],
        title: "Activités — Ki'soa",
        loadComponent: () =>
          import('./features/activities/activities-page').then((m) => m.ActivitiesPage),
      },
      {
        path: 'buildings',
        canActivate: [roleGuard('manager', 'technician')],
        title: "Bâtiments — Ki'soa",
        loadComponent: () =>
          import('./features/buildings/buildings-page').then((m) => m.BuildingsPage),
      },
      {
        path: 'finance',
        canActivate: [roleGuard('manager')],
        title: "Finances — Ki'soa",
        loadComponent: () => import('./features/finance/finance-page').then((m) => m.FinancePage),
      },
      {
        path: 'admin',
        canActivate: [roleGuard('admin')],
        title: "Administration — Ki'soa",
        loadComponent: () =>
          import('./features/admin/admin-overview-page').then((m) => m.AdminOverviewPage),
      },
      {
        path: 'admin/farms',
        canActivate: [roleGuard('admin')],
        title: "Exploitations — Ki'soa",
        loadComponent: () =>
          import('./features/admin/admin-farms-page').then((m) => m.AdminFarmsPage),
      },
      {
        path: 'admin/users',
        canActivate: [roleGuard('admin')],
        title: "Comptes — Ki'soa",
        loadComponent: () =>
          import('./features/admin/admin-users-page').then((m) => m.AdminUsersPage),
      },
    ],
  },
  { path: '**', redirectTo: '' },
];
