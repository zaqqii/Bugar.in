
Cypress.Commands.add('loginOrganizer', () => {
    return cy.env([
        'PENYEDIA_EMAIL',
        'PENYEDIA_PASSWORD'
    ]).then(({ PENYEDIA_EMAIL, PENYEDIA_PASSWORD }) => {

        const email = PENYEDIA_EMAIL;
        const password = PENYEDIA_PASSWORD;

        if (!email || !password) {
            throw new Error(
                'PENYEDIA_EMAIL dan PENYEDIA_PASSWORD wajib diisi.'
            );
        }

        return cy.session(
            ['penyedia', email],
            () => {
                cy.visit('/auth/penyedia-komunitas/login');

                cy.get('#form-login').should('be.visible');

                // Mengisi email
                cy.get('#login-email').should('be.visible');
                cy.get('#login-email').clear();
                cy.get('#login-email').type(email, { delay: 50 });

                // Mengisi password
                cy.get('#login-password').should('be.visible');
                cy.get('#login-password').clear();
                cy.get('#login-password').type(password, {
                    delay: 50,
                    log: false
                });

                // Klik tombol masuk
                cy.get('#btn-masuk-host')
                    .should('be.visible')
                    .click();

                cy.location('pathname', { timeout: 20000 })
                    .should(
                        'eq',
                        '/penyedia-komunitas/dashboard'
                    );
            },
            {
                validate() {
                    cy.request({
                        url: '/penyedia-komunitas/dashboard',
                        followRedirect: false
                    })
                    .its('status')
                    .should('eq', 200);
                }
            }
        );
    });
});


Cypress.Commands.add('visitPenyediaPage', (path) => {

    const pathname = new URL(
        path,
        Cypress.config('baseUrl')
    ).pathname;

    cy.intercept({
        method: 'GET',
        pathname: pathname
    }).as('penyediaPage');

    cy.visit(path);

    cy.wait('@penyediaPage').then(({ response }) => {
        expect(response, 'Respons halaman').to.exist;
        expect(response.statusCode, 'HTTP status').to.eq(200);
    });

    cy.get('body').should('be.visible');

});
