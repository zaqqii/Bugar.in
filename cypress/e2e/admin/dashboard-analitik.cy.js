import { loginAdminReadOnly, blockMutationsReadOnly } from './support/adminAuth';

describe('Admin - Dashboard Analitik', () => {
  beforeEach(() => {
    blockMutationsReadOnly();
    cy.intercept('GET', '/admin/dashboard*').as('loadDashboard');
    loginAdminReadOnly();
    cy.wait('@loadDashboard').its('response.statusCode').should('eq', 200);
  });

  it('memuat halaman dashboard analitik dan komponen utama tanpa error', () => {
    cy.url().should('include', '/admin/dashboard');
    cy.get('main, .admin-main, body').should('be.visible');
    cy.get('body').invoke('text').should('not.be.empty');
  });

  it('menguji interaksi filter/periode atau tab jika tersedia tanpa mutasi', () => {
    cy.get('body').then(($body) => {
      const control = $body
        .find('select, [role="tab"], button[data-period], button:contains("Hari"), button:contains("Bulan")')
        .first();
      if (control.length) {
        cy.wrap(control).click({ force: true });
        cy.get('@blockedMutation.all').should('have.length', 0);
      }
    });
  });
});