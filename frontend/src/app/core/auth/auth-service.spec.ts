import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { AuthService } from './auth-service';

const user = {
  id: 2,
  name: 'Haingo Rakotomalala',
  email: 'haingo@soamiafara.test',
  phone: null,
  role: { value: 'manager' as const, label: "Responsable d'exploitation" },
  is_active: true,
  farm: { id: 1, name: 'Fiompiana Soamiafara' },
};

describe('AuthService', () => {
  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([{ path: 'login', children: [] }]),
      ],
    });
  });

  it('enregistre la session après une connexion réussie', () => {
    const auth = TestBed.inject(AuthService);
    const http = TestBed.inject(HttpTestingController);

    auth.login('haingo@soamiafara.test', 'Kisoa2026!').subscribe();
    http.expectOne('/api/auth/login').flush({
      token: '1|abc',
      token_type: 'Bearer',
      expires_at: new Date(Date.now() + 3_600_000).toISOString(),
      user,
    });

    expect(auth.token()).toBe('1|abc');
    expect(auth.isManager()).toBe(true);
    expect(auth.homeUrl()).toBe('/dashboard');
  });

  it('ignore une session expirée restée dans le stockage local', () => {
    localStorage.setItem(
      'kisoa.session',
      JSON.stringify({
        token: '1|old',
        expiresAt: new Date(Date.now() - 1000).toISOString(),
        user,
      }),
    );

    const auth = TestBed.inject(AuthService);

    expect(auth.token()).toBeNull();
    expect(auth.isAuthenticated()).toBe(false);
    expect(localStorage.getItem('kisoa.session')).toBeNull();
  });

  it('vide la session à la déconnexion', () => {
    localStorage.setItem(
      'kisoa.session',
      JSON.stringify({
        token: '1|abc',
        expiresAt: new Date(Date.now() + 3_600_000).toISOString(),
        user,
      }),
    );
    const auth = TestBed.inject(AuthService);
    const http = TestBed.inject(HttpTestingController);

    auth.logout();
    http.expectOne('/api/auth/logout').flush(null);

    expect(auth.isAuthenticated()).toBe(false);
  });
});
