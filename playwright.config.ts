/*
 * Tarayıcı testleri (Faz 19.14) — yalnızca CI'da çalışır: Playwright ve tarayıcı orada kurulur
 * (`npm install --no-save`, `npx playwright install chromium`); yerelde paket/ikili indirilmez.
 * Yerelde çalıştırmak isteyen: aynı iki komut + `npx playwright test` (sunucu kendiliğinden başlar).
 */
import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './tests/e2e',
    timeout: 30_000,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : 'list',
    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8000',
        locale: 'tr-TR',
        trace: 'retain-on-failure',
    },
    projects: [
        { name: 'masaustu', use: { ...devices['Desktop Chrome'] } },
        { name: 'mobil', use: { ...devices['Pixel 7'] } },
    ],
    webServer: {
        command: 'php artisan serve --host=127.0.0.1 --port=8000',
        url: 'http://127.0.0.1:8000/up',
        reuseExistingServer: true,
        timeout: 60_000,
    },
});
