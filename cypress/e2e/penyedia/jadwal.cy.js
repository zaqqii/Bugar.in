
import './support';

describe('Pengujian Halaman Jadwal Penyedia Komunitas', () => {

    beforeEach(() => {
        cy.loginOrganizer();
    });

    it('Berhasil membuka halaman Jadwal', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/jadwal');

        cy.contains('Kelola Jadwal Latihan').should('be.visible');

        cy.get('#filter-level').should('be.visible');
        cy.get('#filter-status').should('be.visible');

        cy.contains('Sesi Mendatang').should('be.visible');
        cy.contains('Riwayat Selesai').should('be.visible');
    });

    it('Menampilkan pilihan filter jadwal', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/jadwal');

        cy.get('#filter-level').should('exist');
        cy.get('#filter-status').should('exist');
    });

    it('Menampilkan tab jadwal mendatang dan riwayat selesai', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/jadwal');

        cy.contains('a', 'Sesi Mendatang').should('be.visible');
        cy.contains('a', 'Riwayat Selesai').should('be.visible');
    });

    it('Berhasil membuka halaman tambah jadwal', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/jadwal/create');

        cy.get('#title').should('be.visible');
        cy.get('#level').should('be.visible');
        cy.get('#description').should('be.visible');
        cy.get('#location').should('be.visible');
    });

    it('Tombol Batal mengarah kembali ke halaman Jadwal', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/jadwal/create');

        cy.contains('a', 'Batal')
            .should('be.visible')
            .should('have.attr', 'href')
            .then((href) => {
                const actualPath = new URL(
                    href,
                    Cypress.config('baseUrl')
                ).pathname;

                expect(actualPath).to.eq(
                    '/penyedia-komunitas/jadwal'
                );
            });
    });

});
