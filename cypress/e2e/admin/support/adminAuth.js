export function loginAdminReadOnly(email = 'admin@bugar.in', password = 'Admin123!') {
  cy.visit('/admin/login');
  cy.url({ timeout: 15000 }).then((url) => {
    if (url.includes('/auth/selection')) {
      cy.contains('a, button', /portal admin/i, { timeout: 10000 })
        .should('be.visible')
        .click();
    }
  });

  cy.url({ timeout: 15000 }).then((url) => {
    if (!url.includes('/admin/dashboard')) {
      cy.get('#email', { timeout: 10000 }).should('be.visible').clear().type(email);
      cy.get('#password').should('be.visible').clear().type(password, { log: false });

      cy.get('body').then(($body) => {
        const submitBtn = $body
          .find(
            'button.auth-admin-submit, button.admin-submit, form button[type="submit"], button[type="submit"], button:contains("Masuk Console Admin")'
          )
          .first();

        if (submitBtn.length) {
          cy.wrap(submitBtn).click();
        } else {
          cy.get('#password').type('{enter}');
        }
      });

      cy.url({ timeout: 15000 }).should('include', '/admin/dashboard');
    }
  });
}

export function blockMutationsReadOnly() {
  cy.intercept({ method: /POST|PUT|PATCH|DELETE/ }, (req) => {
    // Izinkan proses login admin agar sesi autentikasi bisa terbentuk
    if (req.url.includes('/admin/login')) {
      req.continue();
      return;
    }

    req.reply({
      statusCode: 403,
      body: { message: 'Blocked in read-only E2E test' },
    });
  }).as('blockedMutation');
}