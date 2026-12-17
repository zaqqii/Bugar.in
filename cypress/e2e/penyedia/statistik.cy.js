
import './support';

describe('Pengujian Penyedia - Statistik', () => {

    beforeEach(() => {
        cy.loginOrganizer();
    });

    it('Halaman Statistik berhasil dimuat', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/statistik'
        );

        cy.contains('h1', 'Statistik Komunitas')
            .should('be.visible');

        cy.get('body').should(($body) => {
            const content = $body.text();

            expect(content).to.match(
                /Pendapatan Event Aktif|Belum Ada Data Statistik|Komunitas Belum Tersedia/
            );
        });
    });

    it('Filter periode tersedia', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/statistik'
        );

        cy.get('body').then(($body) => {
            if ($body.find('#period').length > 0) {
                cy.get('#period')
                    .should('be.visible');

                cy.get('#start_date')
                    .should('exist');

                cy.get('#end_date')
                    .should('exist');
            }
        });
    });

    it('Filter periode dapat diterapkan', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/statistik'
        );

        cy.get('body').then(($body) => {
            if ($body.find('#period').length > 0) {

                cy.get('#period option').then(($options) => {
                    const currentValue = Cypress.$('#period').val();

                    const nextValue = [...$options]
                        .map(option => option.value)
                        .find(value =>
                            value && value !== currentValue
                        );

                    if (nextValue) {
                        cy.intercept(
                            'GET',
                            '**/penyedia-komunitas/statistik*'
                        ).as('statisticsFilter');

                        cy.get('#period')
                            .select(nextValue);

                        cy.contains(
                            'button',
                            'Terapkan Filter'
                        ).click();

                        cy.wait('@statisticsFilter')
                            .its('response.statusCode')
                            .should('eq', 200);

                        cy.contains(
                            'h1',
                            'Statistik Komunitas'
                        ).should('be.visible');
                    }
                });
            }
        });
    });

    it('Rincian statistik ditampilkan apabila tersedia', () => {
        cy.visitPenyediaPage(
            '/penyedia-komunitas/statistik'
        );

        cy.get('body').then(($body) => {
            if ($body.find('table').length > 0) {

                cy.contains(
                    'Rincian Statistik per Event'
                ).should('be.visible');

                cy.get('table thead th')
                    .should('have.length.greaterThan', 0);

            } else {
                cy.contains('Belum Ada Data Statistik')
                    .should('be.visible');
            }
        });
    });

});
