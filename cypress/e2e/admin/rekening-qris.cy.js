import { loginAdminReadOnly, blockMutationsReadOnly } from './support/adminAuth';

describe('Admin - Rekening & QRIS', () => {
  beforeEach(() => {
    blockMutationsReadOnly();
    cy.intercept('GET', '/admin/pembayaran-verifikasi*').as('loadPembayaranVerifikasi');
    loginAdminReadOnly();
    cy.visit('/admin/pembayaran-verifikasi');
    cy.wait('@loadPembayaranVerifikasi').its('response.statusCode').should('eq', 200);
  });

  it('memuat halaman rekening & qris dan komponen utama tanpa error', () => {
    cy.url().should('include', '/admin/pembayaran-verifikasi');
    cy.get('main, table, .list, body').should('be.visible');
    cy.get('body').invoke('text').should('not.be.empty');
  });

  it('menguji pencarian, filter, atau tab jika tersedia tanpa mutasi', () => {
    cy.get('body').then(($body) => {
      const searchInput = $body
        .find('input[type="search"], input[name*="search"], input[placeholder*="Cari"]')
        .first();
      if (searchInput.length) {
        cy.wrap(searchInput).clear().type('QRIS');
      }

      const filterOrTab = $body
        .find('[role="tab"], select[name*="status"], select[name*="metode"], button:contains("Pending"), button:contains("Verified")')
        .first();
      if (filterOrTab.length) {
        cy.wrap(filterOrTab).click({ force: true });
      }

      cy.url().should('include', '/admin/pembayaran-verifikasi');
      cy.get('body').should('be.visible');
    });
  });

  it('membuka detail/modal bila tersedia lalu menutupnya tanpa mengubah data', () => {
    cy.get('body').then(($body) => {
      const detailBtn = $body
        .find('a:contains("Detail"), button:contains("Detail"), button:contains("Lihat"), button:contains("Bukti"), [data-action="detail"]')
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