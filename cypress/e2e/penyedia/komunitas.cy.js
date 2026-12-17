
import './support';

describe('Pengujian Penyedia - Komunitas', () => {

    beforeEach(() => {
        cy.loginOrganizer();
    });

    it('Halaman Komunitas berhasil dimuat', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/komunitas');

        cy.contains('h1', 'Komunitas Saya')
            .should('be.visible');
    });

    it('Tombol Edit Cover dan Profil tersedia', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/komunitas');

        cy.contains('a', 'Edit Cover & Profil')
            .should('be.visible')
            .and(
                'have.attr',
                'href',
                '/penyedia-komunitas/akun'
            );
    });

    it('Pratinjau profil komunitas ditampilkan', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/komunitas');

        cy.get('body').then(($body) => {
            const publicLink = $body.find('a').filter((i, el) =>
                el.textContent.trim() === 'Halaman Publik'
            );

            if (publicLink.length > 0) {
                cy.contains('h2').should('be.visible');

                cy.contains('a', 'Halaman Publik')
                    .should('be.visible');

                cy.get('img').should('have.length.greaterThan', 0);

            } else {
                cy.contains('Komunitas Belum Ditemukan')
                    .should('be.visible');
            }
        });
    });

    it('Halaman publik komunitas dapat dibuka', () => {
        cy.visitPenyediaPage('/penyedia-komunitas/komunitas');

        cy.get('body').then(($body) => {
            const publicLink = $body.find('a').filter((i, el) =>
                el.textContent.trim() === 'Halaman Publik'
            );

            if (publicLink.length > 0) {
                const href = publicLink.attr('href');

                const publicPath = new URL(
                    href,
                    Cypress.config('baseUrl')
                ).pathname;

                expect(publicPath).to.match(
                    /^\/user\/communities\/\d+$/
                );

                cy.visitPenyediaPage(publicPath);

                cy.get('h1').should('be.visible');
                cy.get('body').should('be.visible');

            } else {
                cy.log(
                    'Profil publik tidak tersedia karena komunitas belum ditemukan.'
                );
            }
        });
    });

});
