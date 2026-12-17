import { loginAdminReadOnly, blockMutationsReadOnly } from './support/adminAuth';

describe('Admin - Verifikasi Komunitas', () => {
  beforeEach(() => {
    blockMutationsReadOnly();
    cy.intercept('GET', '/admin/verifications*').as('loadVerifications');
    loginAdminReadOnly();
    cy.visit('/admin/verifications');
    cy.wait('@loadVerifications').its('response.statusCode').should('eq', 200);
  });

  it('memuat halaman verifikasi komunitas dan komponen utama tanpa error', () => {
    cy.url().should('include', '/admin/verifications');
    cy.get('main, table, .list, body').should('be.visible');
    cy.get('body').invoke('text').should('not.be.empty');
  });

  it('menguji pencarian, filter, atau tab jika tersedia tanpa mutasi', () => {
    cy.get('body').then(($body) => {
      const searchInput = $body
        .find('input[type="search"], input[name*="search"], input[placeholder*="Cari"]')
        .first();
      if (searchInput.length) {
        cy.wrap(searchInput).clear().type('Komunitas');
      }

      const filterOrTab = $body
        .find('[role="tab"], select[name*="status"], button:contains("Pending"), button:contains("Verified")')
        .first();
      if (filterOrTab.length) {
        cy.wrap(filterOrTab).click({ force: true });
      }

      cy.url().should('include', '/admin/verifications');
      cy.get('body').should('be.visible');
    });
  });

  it('membuka detail/modal bila tersedia lalu menutupnya tanpa approve/reject', () => {
    cy.get('body').then(($body) => {
      const detailBtn = $body
        .find('a:contains("Detail"), button:contains("Detail"), button:contains("Lihat"), [data-action="detail"]')
        .first();
      if (detailBtn.length) {
        cy.wrap(detailBtn).click({ force: true });
        cy.get('body').should('be.visible');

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

      cy.get('body').should('be.visible');
    });
  });
});