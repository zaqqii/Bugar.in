
describe('Pengujian Penyedia - Komunitas', () => {

    beforeEach(() => {
        cy.loginOrganizer();
    });

    it('Berhasil membuka halaman Komunitas', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/komunitas');

        cy.contains('Komunitas Saya').should('be.visible');
    });

    it('Menampilkan tombol Edit Cover & Profil', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/komunitas');

        cy.contains('a', 'Edit Cover & Profil')
            .should('be.visible')
            .should('have.attr', 'href')
            .then((href) => {
                const actualPath = new URL(
                    href,
                    Cypress.config('baseUrl')
                ).pathname;

                expect(actualPath).to.eq(
                    '/penyedia-komunitas/akun'
                );
            });
    });

    it('Menampilkan tautan Halaman Publik', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/komunitas');

        cy.contains('a', 'Halaman Publik')
            .should('be.visible')
            .should('have.attr', 'href')
            .then((href) => {
                const actualPath = new URL(
                    href,
                    Cypress.config('baseUrl')
                ).pathname;

                expect(actualPath).to.match(
                    /^\/user\/communities\/[^/]+$/
                );
            });
    });

});
