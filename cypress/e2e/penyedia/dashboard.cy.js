
import './support';

describe('Pengujian Penyedia - Dashboard', () => {

    beforeEach(() => {
        cy.loginOrganizer();
    });

    it('Dashboard berhasil dimuat', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/dashboard');

        cy.get('aside[aria-label="Sidebar Navigation"]')
            .should('be.visible');

        cy.get('body').then(($body) => {
            if ($body.find('h1.admin-page-header__title').length > 0) {

                cy.get('h1.admin-page-header__title')
                    .should('be.visible')
                    .and('contain.text', 'Selamat Datang');

                cy.contains('h2', 'Event Aktif & Mendatang')
                    .should('be.visible');

                cy.contains('h2', 'Permohonan Masuk')
                    .should('be.visible');

            } else {
                cy.contains('Komunitas Belum Dibuat')
                    .should('be.visible');
            }
        });
    });

    it('Seluruh menu sidebar tersedia', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/dashboard');

        const menus = [
            ['Dashboard', '/penyedia-komunitas/dashboard'],
            ['Komunitas', '/penyedia-komunitas/komunitas'],
            ['Jadwal', '/penyedia-komunitas/jadwal'],
            ['Event', '/penyedia-komunitas/events'],
            ['Pembayaran', '/penyedia-komunitas/pembayaran'],
            ['Statistik', '/penyedia-komunitas/statistik'],
            ['Laporan', '/penyedia-komunitas/laporan']
        ];

        menus.forEach(([name, url]) => {
            cy.contains(
                'aside[aria-label="Sidebar Navigation"] a',
                name
            )
                .should('be.visible')
                .and('have.attr', 'href')
                .then((href) => {
                    const actualPath = new URL(
                        href,
                        Cypress.config('baseUrl')
                    ).pathname;

                    expect(actualPath).to.eq(url);
                });
        });
    });

    it('Navigasi Lihat halaman publik berfungsi', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/dashboard');

        cy.intercept({
            method: 'GET',
            pathname: '/'
        }).as('publicLanding');

        cy.contains(
            'aside[aria-label="Sidebar Navigation"] a',
            'Lihat halaman publik'
        )
            .should('be.visible')
            .click();

        cy.wait('@publicLanding')
            .its('response.statusCode')
            .should('eq', 200);

        cy.location('pathname').should('eq', '/');

        cy.get('body').should('contain.text', 'Bugar.in');
    });

});
