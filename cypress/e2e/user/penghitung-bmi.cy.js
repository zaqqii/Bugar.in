/// <reference types="cypress" />

describe('Ruang Pengguna (Read-Only) — Penghitung BMI (Simulasi Client-Side)', () => {
  beforeEach(() => {
    cy.loginUser();
    cy.intercept('GET', '/user/dashboard*').as('getDashboard');
    cy.visit('/user/dashboard?section=bmi');
    cy.wait('@getDashboard').its('response.statusCode').should('eq', 200);
    cy.get('#nav-bmi').should('have.class', 'nav-item--active');
  });

  it('menampilkan kalkulator BMI Kemenkes RI dan menghitung kategori Kurus, Normal, Gemuk, serta Obesitas di sisi UI', () => {
    cy.get('section[x-show="activeSection === \'bmi\'"]').should('be.visible').within(() => {
      cy.get('#bmi-heading').should('be.visible').and('contain.text', 'Kalkulator Body Mass Index (BMI)');
      cy.contains('Standar Kemenkes RI').should('be.visible');

      // Pastikan mode Laki-laki aktif
      cy.contains('button', 'Laki-laki').click().should('have.attr', 'aria-pressed', 'true');

      // 1. Kategori Normal (170 cm, 65 kg -> 22.5)
      cy.get('#bmi-height-input').clear().type('170');
      cy.get('#bmi-weight-input').clear().type('65');
      cy.get('#bmi-age-input').clear().type('25');
      cy.contains('Hasil Skrining IMT').closest('.rounded-2xl').within(() => {
        cy.contains('22.5').should('be.visible');
        cy.contains('Normal (Ideal)').should('be.visible');
      });

      // 2. Kategori Kurus (175 cm, 50 kg -> 16.3)
      cy.get('#bmi-height-input').clear().type('175');
      cy.get('#bmi-weight-input').clear().type('50');
      cy.contains('Hasil Skrining IMT').closest('.rounded-2xl').within(() => {
        cy.contains('16.3').should('be.visible');
        cy.contains('Kurus (Underweight)').should('be.visible');
      });

      // 3. Kategori Gemuk (170 cm, 75 kg -> 26.0)
      cy.get('#bmi-height-input').clear().type('170');
      cy.get('#bmi-weight-input').clear().type('75');
      cy.contains('Hasil Skrining IMT').closest('.rounded-2xl').within(() => {
        cy.contains('26.0').should('be.visible');
        cy.contains('Gemuk (Overweight)').should('be.visible');
      });

      // 4. Kategori Obesitas (170 cm, 85 kg -> 29.4)
      cy.get('#bmi-height-input').clear().type('170');
      cy.get('#bmi-weight-input').clear().type('85');
      cy.contains('Hasil Skrining IMT').closest('.rounded-2xl').within(() => {
        cy.contains('29.4').should('be.visible');
        cy.contains('Obesitas').should('be.visible');
      });
    });
  });

  it('menyesuaikan batas kategori sesuai gender Perempuan dan memvalidasi input di luar rentang serta usia < 18 tahun', () => {
    cy.get('section[x-show="activeSection === \'bmi\'"]').should('be.visible').within(() => {
      // Ganti ke mode Perempuan (batas normal 17.0 - 23.0)
      cy.contains('button', 'Perempuan').click().should('have.attr', 'aria-pressed', 'true');
      cy.contains('Mode: Perempuan').should('be.visible');

      // 160 cm, 62 kg -> BMI 24.2 -> Gemuk pada standar perempuan (> 23.0)
      cy.get('#bmi-height-input').clear().type('160');
      cy.get('#bmi-weight-input').clear().type('62');
      cy.contains('Hasil Skrining IMT').closest('.rounded-2xl').within(() => {
        cy.contains('24.2').should('be.visible');
        cy.contains('Gemuk (Overweight)').should('be.visible');
      });

      // Catatan usia di bawah 18 tahun
      cy.get('#bmi-age-input').clear().type('15');
      cy.contains('Klasifikasi IMT dewasa Kemenkes ditujukan untuk usia').should('be.visible');

      // Validasi input tidak valid (di luar rentang)
      cy.get('#bmi-height-input').clear().type('30');
      cy.contains('Tinggi badan harus antara 50 hingga 250 cm.').should('be.visible');
      cy.contains('Hasil Skrining IMT').closest('.rounded-2xl').within(() => {
        cy.contains('Periksa Input').should('be.visible');
      });

      // Reset mengembalikan ke nilai default gender aktif (Perempuan: 160 cm, 54 kg, 24 thn)
      cy.contains('button', 'Reset').click();
      cy.get('#bmi-height-input').should('have.value', '160');
      cy.get('#bmi-weight-input').should('have.value', '54');
      cy.get('#bmi-age-input').should('have.value', '24');
    });
  });
});
