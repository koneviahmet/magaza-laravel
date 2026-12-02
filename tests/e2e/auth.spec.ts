import { expect, test } from '@playwright/test';

test('müşteri girişi hatalı bilgide genel mesaj gösterir', async ({ page }) => {
    await page.goto('/giris');
    await page.getByLabel('E-posta').fill('yok@example.test');
    await page.getByLabel('Şifre').fill('yanlis-sifre');
    await page.getByRole('button', { name: 'Giriş yap' }).click();
    await expect(page).toHaveURL(/\/giris$/);
    await expect(page.getByText(/eşleşmiyor/)).toBeVisible();
});

test('yönetim paneli giriş sayfası açılır', async ({ page }) => {
    const response = await page.goto('/yonetim/login');
    expect(response?.status()).toBe(200);
});

test('gizli yollar dışarı açık değil', async ({ request }) => {
    for (const path of ['/.env', '/composer.json', '/storage/logs/laravel.log']) {
        const r = await request.get(path);
        expect([403, 404]).toContain(r.status());
    }
});
