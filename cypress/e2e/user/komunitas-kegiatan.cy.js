/// <reference types="cypress" />

describe('Ruang Pengguna (Read-Only) — Komunitas & Kegiatan', () => {
  beforeEach(() => {
    cy.loginUser();
  });

  it('memuat halaman dashboard Ruang Pengguna dengan status 200 dan menampilkan sidebar lengkap', () => {
    cy.intercept('GET', '/user/dashboard*').as('getDashboard');
    cy.visit('/user/dashboard');
    cy.wait('@getDashboard').its('response.statusCode').should('eq', 200);

    cy.get('#user-sidebar').should('be.visible');
    cy.get('#nav-komunitas').should('be.visible').and('have.class', 'nav-item--active');
    cy.get('#nav-eksplor').should('be.visible');
    cy.get('#nav-events').should('be.visible');
    cy.get('#nav-agenda').should('be.visible');
    cy.get('#nav-leaderboard').should('be.visible');
    cy.get('#nav-bmi').should('be.visible');
    cy.get('#nav-streak').should('be.visible');
    cy.get('#nav-edukasi').should('be.visible');
    cy.get('#nav-riwayat').should('be.visible');
    cy.get('#nav-reports').should('be.visible');
  });

  it('menampilkan panel Pengumuman & Pengingat, Welcome Banner, serta Weekly Streak Hero', () => {
    cy.visit('/user/dashboard?section=komunitas');

    // Bagian Pengumuman & Pengingat
    cy.get('#user-announcements-heading')
      .should('be.visible')
      .and('contain.text', 'Pengumuman & Pengingat');

    // Welcome section & Weekly Streak pada section komunitas
    cy.get('section[x-show="activeSection === \'komunitas\'"]').should('be.visible').within(() => {
      cy.contains('h2', 'Good to see you,').should('be.visible');
      cy.contains('button', 'Eksplor Komunitas').should('be.visible');
      cy.contains('button', 'Lihat Agenda').should('be.visible');
      cy.contains('Weekly Streak').should('be.visible');
    });
  });

  it('navigasi cepat dari Welcome Banner berpindah ke Eksplorasi Komunitas dan Jadwal & Agenda secara read-only', () => {
    cy.visit('/user/dashboard?section=komunitas');

    cy.get('section[x-show="activeSection === \'komunitas\'"]')
      .contains('button', 'Eksplor Komunitas')
      .click();

    cy.get('#nav-eksplor').should('have.class', 'nav-item--active');
    cy.get('section[x-show="activeSection === \'eksplor\'"]').should('be.visible');

    cy.openSidebarSection('komunitas');
    cy.get('section[x-show="activeSection === \'komunitas\'"]')
      .contains('button', 'Lihat Agenda')
      .click();

    cy.get('#nav-agenda').should('have.class', 'nav-item--active');
    cy.get('section[x-show="activeSection === \'agenda\'"]').should('be.visible');
  });
});
