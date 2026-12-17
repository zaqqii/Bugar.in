
import './support';

describe('Pengujian Penyedia - Jadwal', () => {

    beforeEach(() => {
        cy.loginOrganizer();
    });

    it('Halaman Jadwal berhasil dimuat', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/jadwal');

        cy.contains('h1', 'Kelola Jadwal Latihan')
            .should('be.visible');

        cy.get('#filter-level').should('be.visible');
        cy.get('#filter-status').should('be.visible');

        cy.contains('Sesi Mendatang')
            .should('be.visible');

        cy.contains('Riwayat Selesai')
            .should('be.visible');
    });

    it('Tab Riwayat Selesai berfungsi', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/jadwal');

        cy.intercept(
            'GET',
            '**/penyedia-komunitas/jadwal*'
        ).as('jadwalHistory');

        cy.contains('a', 'Riwayat Selesai').click();

        cy.wait('@jadwalHistory')
            .its('response.statusCode')
            .should('eq', 200);

        cy.location('search')
            .should('include', 'tab=history');

        cy.contains('h1', 'Kelola Jadwal Latihan')
            .should('be.visible');
    });

    it('Filter level dapat digunakan', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/jadwal');

        cy.intercept(
            'GET',
            '**/penyedia-komunitas/jadwal*'
        ).as('filterLevel');

        cy.get('#filter-level')
            .select('beginner');

        cy.wait('@filterLevel')
            .its('response.statusCode')
            .should('eq', 200);

        cy.location('search')
            .should('include', 'level=beginner');
    });

    it('Filter status dapat digunakan', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/jadwal');

        cy.intercept(
            'GET',
            '**/penyedia-komunitas/jadwal*'
        ).as('filterStatus');

        cy.get('#filter-status')
            .select('active');

        cy.wait('@filterStatus')
            .its('response.statusCode')
            .should('eq', 200);

        cy.location('search')
            .should('include', 'status=active');
    });

    it('Form Tambah Jadwal dapat dibuka', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/jadwal/create'
        );

        cy.contains('h1', 'Tambah Jadwal Rutin Baru')
            .should('be.visible');

        cy.get('form[method="POST"]')
            .should('be.visible');

        cy.get('#title').should('be.visible');
        cy.get('#level').should('be.visible');
        cy.get('#description').should('be.visible');
        cy.get('#location').should('exist');

        cy.contains('a', 'Batal')
            .should(
                'have.attr',
                'href',
                '/penyedia-komunitas/jadwal'
            );
    });

    it('Tautan detail jadwal tersedia', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/jadwal');

        cy.get('a')
            .contains('Kelola Jadwal')
            .then(($link) => {
                expect($link.attr('href')).to.match(
                    /\/penyedia-komunitas\/jadwal\/\d+$/
                );
            });
    });

});
