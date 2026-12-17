
import './support';

describe('Pengujian Penyedia - Laporan', () => {

    beforeEach(() => {
        cy.loginOrganizer();
    });

    it('Halaman Laporan berhasil dimuat', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/laporan'
        );

        cy.contains('h1', 'Laporan Anggota')
            .should('be.visible');

        cy.get('table').should('be.visible');

        cy.get('table thead th')
            .should('have.length', 6);
    });

    it('Filter status laporan tersedia', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/laporan'
        );

        cy.contains('button', 'Semua')
            .should('be.visible');

        cy.contains('button', 'Belum dicek')
            .should('be.visible');

        cy.contains('button', 'Sedang ditinjau')
            .should('be.visible');

        cy.contains('button', 'Disetujui / Sanksi')
            .should('be.visible');

        cy.contains('button', 'Ditolak')
            .should('be.visible');
    });

    it('Filter laporan berdasarkan status berfungsi', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/laporan'
        );

        cy.intercept(
            'GET',
            '**/penyedia-komunitas/laporan*'
        ).as('reportFilter');

        cy.contains('button', 'Belum dicek')
            .click();

        cy.wait('@reportFilter')
            .its('response.statusCode')
            .should('eq', 200);

        cy.get('table tbody')
            .should('be.visible');
    });

    it('Pagination laporan berfungsi apabila tersedia', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/laporan'
        );

        cy.get('body').then(($body) => {
            const nextButton = [...$body.find('button')]
                .find(button =>
                    button.textContent.includes('Berikutnya')
                );

            if (nextButton) {
                cy.intercept(
                    'GET',
                    '**/penyedia-komunitas/laporan*'
                ).as('reportPagination');

                cy.contains('button', 'Berikutnya')
                    .click();

                cy.wait('@reportPagination')
                    .its('response.statusCode')
                    .should('eq', 200);

                cy.get('table')
                    .should('be.visible');

            } else {
                cy.log(
                    'Pagination tidak tersedia atau hanya satu halaman.'
                );
            }
        });
    });

    it('Detail laporan dapat dibuka secara read-only', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/laporan'
        );

        cy.get('body').then(($body) => {
            const detailLink = $body.find(
                'a[href*="/penyedia-komunitas/laporan/"]'
            ).first();

            if (detailLink.length > 0) {
                const href = detailLink.attr('href');

                const detailPath = new URL(
                    href,
                    Cypress.config('baseUrl')
                ).pathname;

                cy.visitPenyediaPage(detailPath);

                cy.get('h1')
                    .should('be.visible');

            } else {
                cy.contains(
                    'Tidak ada laporan anggota yang ditemukan'
                ).should('be.visible');
            }
        });
    });

});
