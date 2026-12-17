import { loginAdminReadOnly, blockMutationsReadOnly } from './support/adminAuth';

describe('Admin - Data Pengguna', () => {
  beforeEach(() => {
    blockMutationsReadOnly();
    cy.intercept('GET', '/admin/users*').as('loadUsers');
    loginAdminReadOnly();
    cy.visit('/admin/users');
    cy.wait('@loadUsers').its('response.statusCode').should('eq', 200);
  });

  it('memuat halaman data pengguna dan komponen utama tanpa error', () => {
    cy.url().should('include', '/admin/users');
    cy.get('main, table, .list, body').should('be.visible');
    cy.get('body').invoke('text').should('not.be.empty');
  });

  it('menguji pencarian dan dropdown filter tanpa mutasi', () => {
    cy.get('body').then(($body) => {
      const searchInput = $body
        .find('input[type="search"], input[name*="search"], input[placeholder*="Cari"], input[placeholder*="nama"], input[placeholder*="email"]')
        .first();
      if (searchInput.length) {
        cy.wrap(searchInput).clear().type('admin{enter}');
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

      cy.url().should('include', '/admin/users');
      cy.get('body').should('be.visible');
    });
  });

  it('membuka detail/modal pengguna bila tersedia lalu menutupnya tanpa mengubah data', () => {
    cy.get('body').then(($body) => {
      const detailTrigger = $body
        .find('a[href*="/admin/users/"], a:contains("Detail"), button:contains("Detail"), button:contains("Lihat"), [data-action="detail"]')
        .first();

      if (detailTrigger.length) {
        cy.wrap(detailTrigger).click({ force: true });
        cy.get('body').should('be.visible');

        cy.url().then((currentUrl) => {
          if (/\/admin\/users\/\d+/.test(currentUrl)) {
            cy.get('body').then(($detailBody) => {
              const backBtn = $detailBody
                .find('a:contains("Kembali"), button:contains("Kembali"), a[href="/admin/users"]')
                .first();
              if (backBtn.length) {
                cy.wrap(backBtn).click({ force: true });
              } else {
                cy.go('back');
              }
            });
            cy.url().should('include', '/admin/users');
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