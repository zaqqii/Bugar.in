/// <reference types="cypress" />
/// <reference path="../support/index.d.ts" />

describe('Pengujian Login (cy.login) dan Validasi Registrasi (User & Penyedia)', () => {
  beforeEach(() => {
    cy.clearCookies();
    cy.clearLocalStorage();
  });

  // ==========================================================
  // 1. TEST LOGIN MENGGUNAKAN CUSTOM COMMAND cy.login()
  // ==========================================================
  it('berhasil login akun User menggunakan cy.login()', () => {
    cy.login();
    cy.visit('/user/dashboard');
    cy.url({ timeout: 15000 }).should('include', '/user/dashboard');
  });

  it('berhasil login akun Penyedia Komunitas menggunakan cy.login()', () => {
    cy.login('tespenyedia@bugarin.com', '12345678', 'penyedia');
    cy.visit('/penyedia-komunitas/dashboard');
    cy.url({ timeout: 15000 }).should('include', '/penyedia-komunitas/dashboard');
  });

  // ==========================================================
  // 2. TEST VALIDASI FORM REGISTRASI (TANPA MEMBUAT USER BARU)
  // ==========================================================
  it('validasi registrasi User: menolak email yang sudah terdaftar', () => {
    cy.visit('/auth/user/register');

    cy.get('#reg-nama', { timeout: 10000 }).should('be.visible').clear().type('Akun Validasi');
    cy.get('#reg-username').should('be.visible').clear().type('akun_validasi_test');
    cy.get('#reg-email').should('be.visible').clear().type('testing@bugarin.com');
    cy.get('#reg-wa').should('be.visible').clear().type('081234567890');
    cy.get('#reg-password').should('be.visible').clear().type('12345678', { log: false });
    cy.get('#reg-password-confirm').should('be.visible').clear().type('12345678', { log: false });
    cy.get('#reg-terms').check({ force: true }).should('be.checked');

    cy.get('#btn-daftar-sekarang').should('be.visible').click();

    cy.url().should('include', '/auth/user/register');
    cy.contains('Email ini sudah terdaftar, silakan masuk.', { timeout: 10000 }).should('be.visible');
  });

  it('validasi registrasi User: menolak password kurang dari 8 karakter & konfirmasi tidak cocok', () => {
    cy.visit('/auth/user/register');

    cy.get('#reg-nama', { timeout: 10000 }).should('be.visible').clear().type('Akun Validasi');
    cy.get('#reg-username').should('be.visible').clear().type('akun_validasi_test');
    cy.get('#reg-email').should('be.visible').clear().type('validasi.baru@bugarin.com');
    cy.get('#reg-wa').should('be.visible').clear().type('081234567890');
    cy.get('#reg-password').should('be.visible').clear().type('123', { log: false });
    cy.get('#reg-password-confirm').should('be.visible').clear().type('1234', { log: false });
    cy.get('#reg-terms').check({ force: true }).should('be.checked');

    cy.get('#btn-daftar-sekarang').should('be.visible').click();

    cy.url().should('include', '/auth/user/register');
    cy.contains('Kata sandi minimal 8 karakter.', { timeout: 10000 }).should('be.visible');
  });

  it('validasi registrasi Penyedia: menolak email yang sudah terdaftar', () => {
    cy.visit('/auth/penyedia-komunitas/register');

    cy.get('#reg-nama-komunitas', { timeout: 10000 }).should('be.visible').clear().type('Komunitas Validasi');
    cy.get('#reg-sport-category').should('be.visible').clear().type('Lari{enter}');
    cy.get('#reg-kota').should('be.visible').clear().type('Jakarta Selatan{enter}');
    cy.get('#reg-nama-host').should('be.visible').clear().type('Host Validasi');
    cy.get('#reg-email').should('be.visible').clear().type('tespenyedia@bugarin.com');
    cy.get('#reg-whatsapp').should('be.visible').clear().type('081234567890');
    cy.get('#reg-password').should('be.visible').clear().type('12345678', { log: false });
    cy.get('#reg-terms').check({ force: true }).should('be.checked');

    cy.get('#btn-daftar-komunitas').should('be.visible').click();

    cy.url().should('include', '/auth/penyedia-komunitas/register');
    cy.contains('Email ini sudah terdaftar, silakan masuk.', { timeout: 10000 }).should('be.visible');
  });
});
