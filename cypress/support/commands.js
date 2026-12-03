/// <reference types="cypress" />
/// <reference path="./index.d.ts" />
// ***********************************************
// Cypress Custom Commands for Bugar.in
// ***********************************************

/**
 * Custom command untuk registrasi akun baru di Bugar.in (User & Penyedia Komunitas).
 * Kompatibel dengan Cypress v12, v13, v16.2, dan v16.3.
 *
 * @param {string} name - Nama lengkap (user) atau nama host/penanggung jawab (penyedia)
 * @param {string} email - Email unik untuk pendaftaran
 * @param {string} password - Kata sandi minimal 8 karakter
 * @param {{ role?: 'user' | 'penyedia', username?: string, whatsapp?: string, communityName?: string, sportCategory?: string, city?: string }} options - Opsi tambahan
 */
Cypress.Commands.add(
  'registrasi',
  (name = 'Akun Testing', email, password = '12345678', options = {}) => {
    const role = options.role || 'user';
    const targetEmail = email || (role === 'penyedia' ? 'tespenyedia@bugarin.com' : 'testing@bugarin.com');
    const whatsapp = options.whatsapp || '081234567890';

    if (role === 'penyedia') {
      const communityName = options.communityName || `Komunitas ${name}`;
      const sportCategory = options.sportCategory || 'lari';
      const city = options.city || 'Jakarta Selatan';

      cy.visit('/auth/penyedia-komunitas/register');

      cy.get('#reg-nama-komunitas', { timeout: 10000 }).should('be.visible').clear().type(communityName);
      cy.get('#reg-sport-category').should('be.visible').clear().type(`${sportCategory}{enter}`);
      cy.get('#reg-kota').should('be.visible').clear().type(`${city}{enter}`);
      cy.get('#reg-nama-host').should('be.visible').clear().type(name);
      cy.get('#reg-email').should('be.visible').clear().type(targetEmail);
      cy.get('#reg-whatsapp').should('be.visible').clear().type(whatsapp);
      cy.get('#reg-password').should('be.visible').clear().type(password, { log: false });
      cy.get('#reg-terms').check({ force: true }).should('be.checked');

      cy.get('#btn-daftar-komunitas').should('be.visible').and('not.be.disabled').click();
      cy.url({ timeout: 15000 }).should('not.include', '/auth/penyedia-komunitas/register');
      return;
    }

    const safeUsername =
      options.username ||
      targetEmail
        .split('@')[0]
        .replace(/[^a-zA-Z0-9_.]/g, '_')
        .slice(0, 45);

    cy.visit('/auth/user/register');

    cy.get('#reg-nama', { timeout: 10000 }).should('be.visible').clear().type(name);
    cy.get('#reg-username').should('be.visible').clear().type(safeUsername);
    cy.get('#reg-email').should('be.visible').clear().type(targetEmail);
    cy.get('#reg-wa').should('be.visible').clear().type(whatsapp);
    cy.get('#reg-password').should('be.visible').clear().type(password, { log: false });
    cy.get('#reg-password-confirm').should('be.visible').clear().type(password, { log: false });
    cy.get('#reg-terms').check({ force: true }).should('be.checked');

    cy.get('#btn-daftar-sekarang').should('be.visible').and('not.be.disabled').click();
    cy.url({ timeout: 15000 }).should('not.include', '/auth/user/register');
  }
);

/**
 * Helper internal untuk login User maupun Penyedia Komunitas dengan cy.session().
 *
 * @param {string} email - Email atau username
 * @param {string} password - Kata sandi
 * @param {'user' | 'penyedia'} role - Role target login
 */
function loginWithSession(email, password, role = 'user') {
  const targetEmail = email || (role === 'penyedia' ? 'tespenyedia@bugarin.com' : 'testing@bugarin.com');

  return cy.session(
    [role, targetEmail, password],
    () => {
      if (role === 'penyedia') {
        cy.visit('/auth/penyedia-komunitas/login');
        cy.get('#login-email', { timeout: 10000 }).should('be.visible').clear().type(targetEmail);
        cy.get('#login-password').should('be.visible').clear().type(password, { log: false });
        cy.get('#btn-masuk-host').should('be.visible').and('not.be.disabled').click();
        cy.url({ timeout: 15000 }).should('include', '/penyedia-komunitas/dashboard');
        return;
      }

      cy.visit('/auth/user/register?mode=login');
      cy.get('#login-email', { timeout: 10000 }).should('be.visible').clear().type(targetEmail);
      cy.get('#login-password').should('be.visible').clear().type(password, { log: false });
      cy.get('#btn-masuk-sekarang').should('be.visible').and('not.be.disabled').click();
      cy.url({ timeout: 15000 }).should('include', '/user/dashboard');
    },
    {
      cacheAcrossSpecs: true,
    }
  );
}

/**
 * Custom command untuk login User maupun Penyedia Komunitas dengan cy.session()
 * agar session tersimpan lintas test & spec (kompatibel dengan Cypress v12, v13, v16.2, dan v16.3).
 *
 * @param {string} email - Email atau username (untuk user)
 * @param {string} password - Kata sandi
 * @param {'user' | 'penyedia'} role - Role target login
 */
Cypress.Commands.add('login', (email, password = '12345678', role = 'user') => {
  return loginWithSession(email, password, role);
});

/**
 * Alias kompatibilitas untuk test lama yang memanggil cy.loginUser()
 *
 * @param {string} email
 * @param {string} password
 */
Cypress.Commands.add('loginUser', (email, password) => {
  return loginWithSession(email || 'karahmaa25@gmail.com', password || '12345678', 'user');
});

/**
 * Command untuk logout dari akun pengguna melalui tombol di header
 */
Cypress.Commands.add('logoutUser', () => {
  cy.get('#btn-user-logout', { timeout: 8000 }).should('be.visible').click();
  cy.url({ timeout: 10000 }).should('not.include', '/user/dashboard');
});

/**
 * Command untuk navigasi ke section tertentu di dashboard user via sidebar
 */
Cypress.Commands.add('openSidebarSection', (sectionName) => {
  const selector = `#nav-${sectionName}`;
  cy.get(selector, { timeout: 8000 }).should('exist').click();
  cy.get(selector).should('have.class', 'nav-item--active');
});

/**
 * Command untuk login sebagai Administrator Console Ops Bugar.in
 */
Cypress.Commands.add('loginAdmin', (email = 'admin@bugar.in', password = 'Admin123!') => {
  cy.visit('/admin/login');
  cy.url().then((url) => {
    if (!url.includes('/admin/dashboard')) {
      cy.get('#email', { timeout: 10000 }).should('be.visible').clear().type(email);
      cy.get('#password').should('be.visible').clear().type(password);
      cy.get('button.admin-submit').should('be.visible').click();
      cy.url({ timeout: 15000 }).should('include', '/admin/dashboard');
    }
  });
});
