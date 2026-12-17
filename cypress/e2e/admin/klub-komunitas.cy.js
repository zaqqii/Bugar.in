import { loginAdminReadOnly, blockMutationsReadOnly } from './support/adminAuth';

describe('Admin - Klub & Komunitas', () => {
  beforeEach(() => {
    blockMutationsReadOnly();
    cy.intercept('GET', '/admin/communities*').as('loadCommunities');
    loginAdminReadOnly();
    cy.visit('/admin/communities');
    cy.wait('@loadCommunities').its('response.statusCode').should('eq', 200);
  });

  it('memuat halaman klub & komunitas dan komponen utama tanpa error', () => {
    cy.url().should('include', '/admin/communities');
    cy.get('main, table, .list, body').should('be.visible');
    cy.get('body').invoke('text').should('not.be.empty');
  });

  it('menguji pencarian dan dropdown filter tanpa mutasi', () => {
    cy.get('body').then(($body) => {
      const searchInput = $body
        .find('input[type="search"], input[name*="search"], input[placeholder*="Cari"], input[placeholder*="nama"]')
        .first();
      if (searchInput.length) {
        cy.wrap(searchInput).clear().type('Sunday{enter}');
      }

      const selects = $body.find('select');
      if (selects.length) {
        cy.wrap(selects.first()).then(($sel) => {
          const optionCount = $sel.find('option').length;
          if (optionCount > 1) {
            cy.wrap($sel).select(1, { force: true });
          }
        });
      }

      cy.url().should('include', '/admin/communities');
      cy.get('body').should('be.visible');
    });
  });

  it('membuka halaman detail komunitas lalu kembali ke daftar tanpa aksi mutasi', () => {
    cy.get('body').then(($body) => {
      const detailLink = $body
        .find('a[href*="/admin/communities/"], a:contains("Detail"), button:contains("Detail")')
        .first();
      if (detailLink.length) {
        cy.wrap(detailLink).click({ force: true });
        cy.url().should('match', /\/admin\/communities\/\d+/);
        cy.get('body').should('be.visible');

        // Kembali ke daftar tanpa mengklik tombol Tangguhkan / Cabut Verifikasi
        cy.get('body').then(($detailBody) => {
          const backBtn = $detailBody
            .find('a:contains("Kembali ke Daftar"), button:contains("Kembali ke Daftar"), a[href="/admin/communities"]')
            .first();
          if (backBtn.length) {
            cy.wrap(backBtn).click({ force: true });
          } else {
            cy.go('back');
          }
        });

        cy.url().should('include', '/admin/communities');
      }
    });
  });
});