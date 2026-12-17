
import './support';

describe('Pengujian Penyedia - Pembayaran', () => {

    beforeEach(() => {
        cy.loginOrganizer();
    });

    it('Menu Pembayaran tersedia pada sidebar', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/dashboard');

        cy.contains(
            'aside[aria-label="Sidebar Navigation"] a',
            'Pembayaran'
        )
            .should('be.visible')
            .and(
                'have.attr',
                'href',
                '/penyedia-komunitas/pembayaran'
            );
    });

    it('URL tujuan menu Pembayaran sesuai', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/dashboard');

        cy.get(
            'aside[aria-label="Sidebar Navigation"] a'
        )
            .contains('Pembayaran')
            .should('have.attr', 'href')
            .and(
                'include',
                '/penyedia-komunitas/pembayaran'
            );
    });

});
