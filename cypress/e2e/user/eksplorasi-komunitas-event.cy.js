/// <reference types="cypress" />

describe('Ruang Pengguna (Read-Only) — Eksplorasi Komunitas & Eksplorasi Event', () => {
  beforeEach(() => {
    cy.loginUser();
  });

  context('Menu 2: Eksplorasi Komunitas', () => {
    it('menampilkan halaman Eksplorasi Komunitas serta fitur pencarian, filter kota & kategori, dan reset tanpa submit gabung', () => {
      cy.intercept('GET', '/user/dashboard*').as('getDashboard');
      cy.visit('/user/dashboard?section=eksplor');
      cy.wait('@getDashboard').its('response.statusCode').should('eq', 200);

      cy.get('#nav-eksplor').should('have.class', 'nav-item--active');

      cy.get('section[x-show="activeSection === \'eksplor\'"]').should('be.visible').within(() => {
        cy.contains('h2', 'Temukan Ritme & Rekan Olahragamu').should('be.visible');
        cy.contains('Aktivitas Pekan Ini').should('be.visible');
        cy.contains('Menampilkan').should('be.visible');

        // Pencarian kata kunci (client-side Alpine filter, read-only)
        cy.get('input[placeholder="Nama komunitas atau kota..."]')
          .should('be.visible')
          .clear()
          .type('zzznonexistentcommunity999');

        cy.contains('dari total 0 Komunitas Aktif').should('be.visible');

        // Reset filter mengembalikan daftar
        cy.contains('button', 'Reset').should('be.visible').click();
        cy.get('input[placeholder="Nama komunitas atau kota..."]').should('have.value', '');

        // Buka dropdown Filter Kota & Kategori
        cy.contains('button', 'Filter Kota & Kategori')
          .should('be.visible')
          .click()
          .should('have.attr', 'aria-expanded', 'true');

        // Pilih kota pertama jika tersedia opsi selain "Semua Wilayah"
        cy.get('select[x-model="exploreCity"]').should('be.visible').then(($select) => {
          const options = $select.find('option');
          if (options.length > 1) {
            const firstCityVal = options.eq(1).val();
            cy.wrap($select).select(firstCityVal);
          }
        });

        // Ceklist kategori pertama jika tersedia
        cy.get('input[type="checkbox"][x-model="exploreCategories"]').then(($checks) => {
          if ($checks.length > 0) {
            cy.wrap($checks.first()).check({ force: true }).should('be.checked');
          }
        });

        // Reset kembali agar state bersih
        cy.contains('button', 'Reset').click();
      });
    });

    it('menampilkan modal detail jadwal komunitas secara read-only jika tersedia', () => {
      cy.intercept('GET', '/user/schedules/*/availability').as('getAvailability');
      cy.visit('/user/dashboard?section=eksplor');

      cy.get('section[x-show="activeSection === \'eksplor\'"]').should('be.visible').then(($section) => {
        const detailBtns = $section.find('button:contains("Detail"):visible');
        if (detailBtns.length > 0) {
          cy.wrap(detailBtns.first()).click();
          cy.wait('@getAvailability').its('response.statusCode').should('eq', 200);
          // Tutup modal menggunakan Escape tanpa klik tombol daftar/gabung
          cy.get('body').type('{esc}');
        } else {
          // Pastikan empty state atau kartu tanpa jadwal tetap tampil rapi
          cy.wrap($section).should('contain.text', 'Komunitas');
        }
      });
    });

    it('endpoint /user/explore merespons status 200 secara read-only', () => {
      cy.request('/user/explore').its('status').should('eq', 200);
    });
  });

  context('Menu 3: Eksplorasi Event', () => {
    it('menampilkan daftar Eksplorasi Event atau empty state tanpa melakukan pendaftaran', () => {
      cy.intercept('GET', '/user/dashboard*').as('getDashboard');
      cy.visit('/user/dashboard?section=events');
      cy.wait('@getDashboard').its('response.statusCode').should('eq', 200);

      cy.get('#nav-events').should('have.class', 'nav-item--active');

      cy.get('section[x-show="activeSection === \'events\'"]').should('be.visible').within(() => {
        cy.contains('h3', 'Eksplorasi Event Mendatang').should('be.visible');
        cy.contains('Event Tersedia').should('be.visible');

        cy.root().then(($section) => {
          const eventCards = $section.find('.event-card');
          if (eventCards.length > 0) {
            cy.wrap(eventCards.first()).within(() => {
              cy.get('h4').should('be.visible').and('not.be.empty');
              cy.contains('Kuota:').should('be.visible');
            });
          } else {
            cy.contains('h4', 'Belum Ada Event Mendatang').should('be.visible');
          }
        });
      });
    });
  });
});
