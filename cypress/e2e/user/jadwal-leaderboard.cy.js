/// <reference types="cypress" />

describe('Ruang Pengguna (Read-Only) — Jadwal & Agenda serta Leaderboard Olahraga', () => {
  beforeEach(() => {
    cy.loginUser();
  });

  context('Menu 4: Jadwal & Agenda', () => {
    it('menampilkan Jadwal & Agenda beserta filter komunitas, jenis kegiatan, status, dan switch tampilan kalender/list', () => {
      cy.intercept('GET', '/user/dashboard*').as('getDashboard');
      cy.visit('/user/dashboard?section=agenda');
      cy.wait('@getDashboard').its('response.statusCode').should('eq', 200);

      cy.get('#nav-agenda').should('have.class', 'nav-item--active');

      cy.get('section[x-show="activeSection === \'agenda\'"]').should('be.visible').within(() => {
        cy.contains('h3', 'Jadwal & Agenda Olahraga').should('be.visible');

        // Filter dropdown komunitas & jenis kegiatan
        cy.get('#agenda-community-filter').should('be.visible');
        cy.get('#agenda-type-filter').should('be.visible').select('latihan_rutin');
        cy.get('#agenda-type-filter').should('have.value', 'latihan_rutin');
        cy.get('#agenda-type-filter').select('all');

        // Filter segmen: Terpopuler, Diikuti Saya, Semua
        cy.contains('button', 'Terpopuler').should('be.visible').click();
        cy.contains('Menampilkan jadwal dengan kepadatan peserta').should('be.visible');

        cy.contains('button', 'Diikuti Saya').should('be.visible').click();
        cy.contains('Menampilkan jadwal yang sudah kamu ikuti').should('be.visible');

        cy.contains('button', 'Semua').should('be.visible').click();

        // Navigasi bulan pada tampilan kalender
        cy.get('button[aria-label="Bulan berikutnya"]').should('be.visible').click();
        cy.get('button[aria-label="Bulan sebelumnya"]').should('be.visible').click();
        cy.contains('button', 'Hari Ini').should('be.visible').click();

        // Beralih ke tampilan Daftar List lalu kembali ke Kalender Bulan
        cy.contains('button', 'Daftar List').should('be.visible').click();
        cy.contains('button', 'Kalender Bulan').should('be.visible').click();
      });
    });
  });

  context('Menu 5: Leaderboard Olahraga', () => {
    it('menampilkan Leaderboard Cabang Olahraga beserta tab kategori atau empty state dengan rapi', () => {
      cy.intercept('GET', '/user/dashboard*').as('getDashboard');
      cy.visit('/user/dashboard?section=leaderboard');
      cy.wait('@getDashboard').its('response.statusCode').should('eq', 200);

      cy.get('#nav-leaderboard').should('have.class', 'nav-item--active');

      cy.get('section[x-show="activeSection === \'leaderboard\'"]').should('be.visible').within(() => {
        cy.contains('h3', 'Leaderboard Cabang Olahraga').should('be.visible');
        cy.contains('Periode:').should('be.visible');

        cy.root().then(($section) => {
          const sportTabs = $section.find('[role="tablist"][aria-label="Cabang olahraga leaderboard"] [role="tab"]');
          if (sportTabs.length > 0) {
            cy.wrap(sportTabs.first()).should('be.visible').and('have.attr', 'aria-selected', 'true');
            cy.contains('Podium Kehormatan').should('be.visible');

            if (sportTabs.length > 1) {
              cy.wrap(sportTabs.eq(1)).click().should('have.attr', 'aria-selected', 'true');
            }
          } else {
            cy.contains('h4', 'Belum ada kehadiran pada periode ini').should('be.visible');
          }
        });
      });
    });
  });
});
