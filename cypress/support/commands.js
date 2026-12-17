// ***********************************************
// Cypress Custom Commands for Bugar.in
// ***********************************************

/**
 * Helper internal: ambil kredensial dengan urutan prioritas:
 * 1. Parameter langsung pada command (jika diberikan)
 * 2. cy.env([emailEnvKey, passwordEnvKey]) (aturan Cypress 16+)
 * 3. Fallback cypress/fixtures/auth.json (agar tidak perlu hardcode di script)
 */
function withCredentials(email, password, emailEnvKey, passwordEnvKey, fixtureRole, roleLabel, callback) {
  if (email && password) {
    callback(email, password);
    return;
  }

  cy.env([emailEnvKey, passwordEnvKey]).then((env = {}) => {
    const resolvedEmail = email || env[emailEnvKey];
    const resolvedPassword = password || env[passwordEnvKey];

    if (resolvedEmail && resolvedPassword) {
      callback(resolvedEmail, resolvedPassword);
      return;
    }

    cy.fixture('auth.json').then((auth) => {
      const fallbackEmail = resolvedEmail || auth?.[fixtureRole]?.email;
      const fallbackPassword = resolvedPassword || auth?.[fixtureRole]?.password;

      if (!fallbackEmail || !fallbackPassword) {
        throw new Error(
          `Kredensial ${roleLabel} belum dikonfigurasi. Set env '${emailEnvKey}' & '${passwordEnvKey}' via --env / cypress.env.json atau isi cypress/fixtures/auth.json.`
        );
      }

      callback(fallbackEmail, fallbackPassword);
    });
  });
}

/**
 * Login sebagai Admin Console Bugar.in dengan cy.session()
 * Route: /admin/login -> /admin/dashboard
 * Env keys: ADMIN_EMAIL, ADMIN_PASSWORD
 */
Cypress.Commands.add('loginAdmin', (email, password) => {
  withCredentials(email, password, 'ADMIN_EMAIL', 'ADMIN_PASSWORD', 'admin', 'Admin', (adminEmail, adminPassword) => {
    cy.session(
      ['admin-session', adminEmail],
      () => {
        cy.visit('/admin/login');
        cy.get('#email').should('be.visible').clear().type(adminEmail);
        cy.get('#password').should('be.visible').clear().type(adminPassword, { log: false });
        cy.get('button.auth-admin-submit[type="submit"]').should('be.visible').click();
        cy.url().should('include', '/admin/dashboard');
      },
      {
        validate() {
          cy.request({
            url: '/admin/dashboard',
            followRedirect: false,
            failOnStatusCode: false,
          }).its('status').should('eq', 200);
        },
      }
    );
  });
});

/**
 * Login sebagai Organizer / Penyedia Komunitas Bugar.in dengan cy.session()
 * Route: /auth/penyedia-komunitas/login -> /penyedia-komunitas/dashboard
 * Env keys: ORGANIZER_EMAIL, ORGANIZER_PASSWORD
 */
Cypress.Commands.add('loginOrganizer', (email, password) => {
  withCredentials(
    email,
    password,
    'ORGANIZER_EMAIL',
    'ORGANIZER_PASSWORD',
    'organizer',
    'Organizer',
    (organizerEmail, organizerPassword) => {
      cy.session(
        ['organizer-session', organizerEmail],
        () => {
          cy.visit('/auth/penyedia-komunitas/login');
          cy.get('#slide-login #login-email').should('be.visible').clear().type(organizerEmail);
          cy.get('#slide-login #login-password').should('be.visible').clear().type(organizerPassword, { log: false });
          cy.get('#btn-masuk-host').should('be.visible').click();
          cy.url().should('include', '/penyedia-komunitas/dashboard');
        },
        {
          validate() {
            cy.request({
              url: '/penyedia-komunitas/dashboard',
              followRedirect: false,
              failOnStatusCode: false,
            }).its('status').should('eq', 200);
          },
        }
      );
    }
  );
});

/**
 * Login sebagai User / Pengguna (Ruang Pengguna) Bugar.in dengan cy.session()
 * Route: /auth/user/login -> /user/dashboard
 * Env keys: USER_EMAIL, USER_PASSWORD
 */
Cypress.Commands.add('loginUser', (email, password) => {
  withCredentials(email, password, 'USER_EMAIL', 'USER_PASSWORD', 'user', 'User', (userEmail, userPassword) => {
    cy.session(
      ['user-session', userEmail],
      () => {
        cy.visit('/auth/user/login');
        cy.get('#slide-login #login-email').should('be.visible').clear().type(userEmail);
        cy.get('#slide-login #login-password').should('be.visible').clear().type(userPassword, { log: false });
        cy.get('#btn-masuk-sekarang').should('be.visible').click();
        cy.url().should('include', '/user/dashboard');
      },
      {
        validate() {
          cy.request({
            url: '/user/dashboard',
            followRedirect: false,
            failOnStatusCode: false,
          }).its('status').should('eq', 200);
        },
      }
    );
  });
});

/**
 * Logout dari akun pengguna melalui tombol di header
 */
Cypress.Commands.add('logoutUser', () => {
  cy.get('#btn-user-logout').should('be.visible').click();
  cy.url().should('not.include', '/user/dashboard');
});

/**
 * Navigasi ke section tertentu di dashboard user via sidebar
 */
Cypress.Commands.add('openSidebarSection', (sectionName) => {
  const selector = `#nav-${sectionName}`;
  cy.get(selector).should('be.visible').click();
  cy.get(selector).should('have.class', 'nav-item--active');
});
