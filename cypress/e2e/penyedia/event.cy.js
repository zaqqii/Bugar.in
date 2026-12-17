
import './support';

describe('Pengujian Penyedia - Event', () => {

    beforeEach(() => {
        cy.loginOrganizer();
    });

    it('Menu Event tersedia pada sidebar', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/dashboard');

        cy.contains(
            'aside[aria-label="Sidebar Navigation"] a',
            'Event'
        )
            .should('be.visible')
            .and('have.attr', 'href')
            .then((href) => {
                const actualPath = new URL(
                    href,
                    Cypress.config('baseUrl')
                ).pathname;

                expect(actualPath).to.eq(
                    '/penyedia-komunitas/events'
                );
            });
    });

    it('Form Tambah Event berhasil dibuka', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/events/create'
        );

        cy.get('#eventForm')
            .should('be.visible');

        cy.get('#title').should('be.visible');
        cy.get('#description').should('exist');
        cy.get('#event_date').should('exist');
        cy.get('#registration_close_at').should('exist');
        cy.get('#start_time').should('exist');
        cy.get('#end_time').should('exist');
        cy.get('#location').should('exist');
        cy.get('#maps_url').should('exist');
    });

    it('Form Event menyediakan navigasi kembali', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/events/create'
        );

        cy.contains('a', 'Kembali ke Daftar Event')
            .should('be.visible')
            .and('have.attr', 'href')
            .then((href) => {
                const actualPath = new URL(
                    href,
                    Cypress.config('baseUrl')
                ).pathname;

                expect(actualPath).to.eq(
                    '/penyedia-komunitas/events'
                );
            });
    });

});
