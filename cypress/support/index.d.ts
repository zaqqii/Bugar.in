/// <reference types="cypress" />

declare namespace Cypress {
  interface Chainable<Subject = any> {
    registrasi(
      name?: string,
      email?: string,
      password?: string,
      options?: {
        role?: 'user' | 'penyedia';
        username?: string;
        whatsapp?: string;
        communityName?: string;
        sportCategory?: string;
        city?: string;
      }
    ): Chainable<void>;

    login(
      email?: string,
      password?: string,
      role?: 'user' | 'penyedia'
    ): Chainable<any>;

    loginUser(email?: string, password?: string): Chainable<any>;

    logoutUser(): Chainable<void>;

    openSidebarSection(sectionName: string): Chainable<void>;

    loginAdmin(email?: string, password?: string): Chainable<void>;
  }
}
