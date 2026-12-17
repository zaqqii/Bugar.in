
describe('Pengujian Penyedia - Pembayaran', () => {

    beforeEach(() => {
        cy.loginOrganizer();
    });

    it('Menu Pembayaran tersedia di sidebar', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/dashboard');

        cy.get('aside[aria-label="Sidebar Navigation"]')
            .contains('Pembayaran')
            .closest('a')
            .should('be.visible');
    });

    it('Menu Pembayaran mengarah ke halaman Pembayaran', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/dashboard');

        cy.get('aside[aria-label="Sidebar Navigation"]')
            .contains('Pembayaran')
            .closest('a')
            .should('have.attr', 'href')
            .then((href) => {
                const actualPath = new URL(
                    href,
                    Cypress.config('baseUrl')
                ).pathname;

                expect(actualPath).to.eq(
                    '/penyedia-komunitas/pembayaran'
                );
            });
    });

});
