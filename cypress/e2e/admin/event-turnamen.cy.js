import { loginAdminReadOnly, blockMutationsReadOnly } from './support/adminAuth';

describe('Admin - Event & Turnamen', () => {
  beforeEach(() => {
    blockMutationsReadOnly();
    cy.intercept('GET', '/admin/events*').as('loadEvents');
    loginAdminReadOnly();
    cy.visit('/admin/events');
    cy.wait('@loadEvents').its('response.statusCode').should('eq', 200);
  });

  it('memuat halaman event & turnamen dan komponen utama tanpa error', () => {
    cy.url().should('include', '/admin/events');
    cy.get('main, table, .list, body').should('be.visible');
    cy.get('body').invoke('text').should('not.be.empty');
  });

  it('menguji pencarian dan dropdown filter tanpa mutasi', () => {
    cy.get('body').then(($body) => {
      const searchInput = $body
        .find('input[placeholder*="judul event"], input[placeholder*="Cari"], input[type="search"], input[name*="search"]')
        .first();
      if (searchInput.length) {
        cy.wrap(searchInput).clear().type('Padel');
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

    cy.url().should('include', '/admin/events');
    cy.get('body').should('be.visible');
  });

  it('membuka detail/modal event bila tersedia lalu menutupnya tanpa mengubah data', () => {
    cy.get('body').then(($body) => {
      const detailTrigger = $body
        .find('a[href*="/admin/events/"], a:contains("Detail"), button:contains("Detail"), button:contains("Lihat"), [data-action="detail"]')
        .first();

      if (detailTrigger.length) {
        cy.wrap(detailTrigger).click({ force: true });
        cy.get('body').should('be.visible');

        cy.url().then((currentUrl) => {
          if (/\/admin\/events\/\d+/.test(currentUrl)) {
            cy.get('body').then(($detailBody) => {
              const backBtn = $detailBody
                .find('a:contains("Kembali"), button:contains("Kembali"), a[href="/admin/events"]')
                .first();
              if (backBtn.length) {
                cy.wrap(backBtn).click({ force: true });
              } else {
                cy.go('back');
              }
            });
            cy.url().should('include', '/admin/events');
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