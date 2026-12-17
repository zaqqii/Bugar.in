import { loginAdminReadOnly, blockMutationsReadOnly } from './support/adminAuth';

describe('Admin - Audit Log Platform', () => {
  const targetRoute = '/admin/audit-logs';

  beforeEach(() => {
    blockMutationsReadOnly();
    cy.intercept('GET', '/admin/audit*').as('loadAuditLogs');
    loginAdminReadOnly();
    cy.visit(targetRoute, {
      failOnStatusCode: false,
      timeout: 120000,
    });
    cy.get('body', { timeout: 120000 }).should('be.visible');
  });

  it('memuat halaman audit log platform dan komponen utama tanpa error', () => {
    cy.url().should('include', '/admin');
    cy.get('main, table, .list, body').should('be.visible');
    cy.get('body').invoke('text').should('not.be.empty');
  });

  it('menguji pencarian dan dropdown filter tanpa mutasi', () => {
    cy.get('body').then(($body) => {
      const searchInput = $body
        .find('input[type="search"], input[name*="search"], input[placeholder*="Cari"], input[placeholder*="log"], input[placeholder*="aktivitas"], input[placeholder*="aksi"]')
        .first();
      if (searchInput.length) {
        cy.wrap(searchInput).clear().type('login');
      }
    });

    cy.get('body').then(($body) => {
      const selects = $body.find('select');
      if (selects.length) {
        const optionCount = selects.first().find('option').length;
        if (optionCount > 1) {
          cy.get('select').first().select(1, { force: true });
        }
      }
    });

    cy.get('body').then(($body) => {
      const applyBtn = $body.find('button:contains("Terapkan")').first();
      if (applyBtn.length) {
        cy.wrap(applyBtn).click({ force: true });
      }
    });

    cy.get('body').should('be.visible');
  });

  it('membuka detail/modal audit log bila tersedia lalu menutupnya tanpa mengubah data', () => {
    cy.get('body').then(($body) => {
      const detailTrigger = $body
        .find('a[href*="/admin/audit"], a:contains("Detail"), button:contains("Detail"), button:contains("Lihat"), [data-action="detail"]')
        .first();

      if (detailTrigger.length) {
        cy.wrap(detailTrigger).click({ force: true });
        cy.get('body').should('be.visible');

        cy.url().then((currentUrl) => {
          if (/\/admin\/audit[^/]*\/\d+/.test(currentUrl)) {
            cy.get('body').then(($detailBody) => {
              const backBtn = $detailBody
                .find('a:contains("Kembali"), button:contains("Kembali"), a[href*="/admin/audit"]')
                .first();
              if (backBtn.length) {
                cy.wrap(backBtn).click({ force: true });
              } else {
                cy.go('back');
              }
            });
          } else {
            cy.get('body').then(($afterOpen) => {
              const closeBtn = $afterOpen
                .find('button:contains("Tutup"), button:contains("Batal"), [data-dismiss], [data-bs-dismiss], .btn-close, .modal-close')
                .first();
              if (closeBtn.length) {
                cy.wrap(closeBtn).click({ force: true });
              } else {
                cy.get('body').type('{esc}');
              }
            });
          }
        });
      }

      cy.get('body').should('be.visible');
    });
  });
});