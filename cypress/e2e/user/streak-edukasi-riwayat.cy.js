/// <reference types="cypress" />

describe('Ruang Pengguna (Read-Only) — Streak & Poin, Menu Edukasi, Riwayat Aktivitas, dan Riwayat Laporan', () => {
  beforeEach(() => {
    cy.loginUser();
  });

  context('Menu 7: Streak & Poin Olahraga', () => {
    it('menampilkan ringkasan Streak & Poin Olahraga serta halaman riwayat poin dan aktivitas terverifikasi (status 200)', () => {
      cy.intercept('GET', '/user/dashboard*').as('getDashboard');
      cy.visit('/user/dashboard?section=streak');
      cy.wait('@getDashboard').its('response.statusCode').should('eq', 200);

      cy.get('#nav-streak').should('have.class', 'nav-item--active');

      cy.get('section[x-show="activeSection === \'streak\'"]').should('be.visible').within(() => {
        cy.contains('h3', 'Streak & Poin Olahraga').should('be.visible');
        cy.contains('Rekor Streak').should('be.visible');
        cy.contains('Pekan Berjalan').should('be.visible');
        cy.contains('Total Kehadiran').should('be.visible');
        cy.contains('weeks').should('be.visible');
      });

      // Verifikasi halaman standalone Riwayat Aktivitas Terverifikasi
      cy.intercept('GET', '/user/riwayat/aktivitas*').as('getVerifiedHistory');
      cy.visit('/user/riwayat/aktivitas');
      cy.wait('@getVerifiedHistory').its('response.statusCode').should('eq', 200);
      cy.contains('h2', 'Riwayat Aktivitas Terverifikasi').should('be.visible');

      // Verifikasi halaman standalone Riwayat Gerak Poin
      cy.intercept('GET', '/user/riwayat/poin*').as('getPointsHistory');
      cy.visit('/user/riwayat/poin');
      cy.wait('@getPointsHistory').its('response.statusCode').should('eq', 200);
      cy.contains('h2', 'Riwayat Gerak Poin').should('be.visible');
    });
  });

  context('Menu 8: Menu Edukasi', () => {
    it('menampilkan daftar artikel Edukasi & Tips Olahraga dan dapat membuka halaman detail artikel jika tersedia', () => {
      cy.intercept('GET', '/user/dashboard*').as('getDashboard');
      cy.visit('/user/dashboard?section=edukasi');
      cy.wait('@getDashboard').its('response.statusCode').should('eq', 200);

      cy.get('#nav-edukasi').should('have.class', 'nav-item--active');

      cy.get('section[x-show="activeSection === \'edukasi\'"]').should('be.visible').within(() => {
        cy.contains('h3', 'Edukasi & Tips Olahraga').should('be.visible');
      });

      cy.get('section[x-show="activeSection === \'edukasi\'"]').then(($section) => {
        const readLinks = $section.find('a[href*="/user/edukasi/"]:visible');
        if (readLinks.length > 0) {
          cy.intercept('GET', '/user/edukasi/*').as('getArticleDetail');
          cy.wrap(readLinks.first()).click();
          cy.wait('@getArticleDetail').its('response.statusCode').should('eq', 200);

          cy.url().should('include', '/user/edukasi/');
          cy.get('article h1').should('be.visible').and('not.be.empty');
          cy.contains('a', 'Kembali ke Menu Edukasi').should('be.visible');
        } else {
          cy.wrap($section).contains('Belum ada konten edukasi yang diterbitkan.').should('be.visible');
        }
      });

      // Verifikasi halaman indeks edukasi standalone
      cy.request('/user/edukasi').its('status').should('eq', 200);
    });
  });

  context('Menu 9: Riwayat Aktivitas', () => {
    it('menampilkan Riwayat Aktivitas & Keanggotaan serta modal detail rekap sesi atau empty state', () => {
      cy.intercept('GET', '/user/dashboard*').as('getDashboard');
      cy.visit('/user/dashboard?section=riwayat');
      cy.wait('@getDashboard').its('response.statusCode').should('eq', 200);

      cy.get('#nav-riwayat').should('have.class', 'nav-item--active');

      cy.get('section[x-show="activeSection === \'riwayat\'"]').should('be.visible').within(() => {
        cy.contains('h3', 'Riwayat Aktivitas & Keanggotaan').should('be.visible');
      });

      cy.get('section[x-show="activeSection === \'riwayat\'"]').then(($section) => {
        const detailBtns = $section.find('button:contains("Lihat Detail"):visible');
        if (detailBtns.length > 0) {
          cy.wrap(detailBtns.first()).click();
          cy.get('[role="dialog"][aria-labelledby="activity-detail-modal-title"]')
            .should('be.visible')
            .within(() => {
              cy.get('#activity-detail-modal-title').should('be.visible').and('not.be.empty');
              cy.contains('Total Event Diikuti').should('be.visible');
              cy.contains('Sesi Aktif').should('be.visible');
              cy.contains('Sudah Hadir').should('be.visible');
              cy.contains('button', 'Tutup').click();
            });
          cy.get('[role="dialog"][aria-labelledby="activity-detail-modal-title"]').should('not.be.visible');
        } else {
          cy.wrap($section).contains('h4', 'Belum Bergabung dengan Komunitas').should('be.visible');
        }
      });
    });
  });

  context('Menu 10: Riwayat Laporan', () => {
    it('memuat halaman Riwayat Laporan dengan status 200 dan menampilkan daftar laporan atau empty state tanpa mengirim laporan baru', () => {
      cy.intercept('GET', '/user/reports*').as('getReports');
      cy.visit('/user/dashboard');
      cy.get('#nav-reports').should('be.visible').click();
      cy.wait('@getReports').its('response.statusCode').should('eq', 200);

      cy.url().should('include', '/user/reports');
      cy.get('#nav-reports').should('have.class', 'nav-item--active');
      cy.contains('h1', 'Riwayat laporan').should('be.visible');

      cy.get('body').then(($body) => {
        if ($body.text().includes('Belum ada riwayat laporan')) {
          cy.contains('h3', 'Belum ada riwayat laporan').should('be.visible');
        } else {
          cy.contains(/Belum dicek|Sedang ditinjau|Selesai|Ditolak/).should('be.visible');
        }
      });
    });
  });
});
