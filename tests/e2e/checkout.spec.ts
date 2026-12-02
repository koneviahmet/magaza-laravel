import { expect, test } from '@playwright/test';

// Demo katalog (DemoCatalogSeeder): stoklu, tek varyantlı ürün.
const PRODUCT = '/urun/kuka-tesbih-33luk-gumus-islemeli';

test('misafir havale ile sipariş verir', async ({ page }) => {
    await page.goto(PRODUCT);
    await page.getByRole('button', { name: /Sepete ekle/ }).click();
    await expect(page).toHaveURL(/\/sepet$/);
    await expect(page.getByRole('heading', { name: 'Sepetim' })).toBeVisible();

    await page.goto('/odeme');
    await page.locator('input[name="email"]').fill('e2e@example.test');
    await page.locator('input[name="phone"]').fill('05551112233');
    await page.locator('input[name="shipping[first_name]"]').fill('Deneme');
    await page.locator('input[name="shipping[last_name]"]').fill('Alıcı');
    await page.locator('#shipping-province_id').selectOption('34');
    await page.locator('input[name="shipping[district]"]').fill('Kadıköy');
    await page.locator('input[name="shipping[address_line]"]').fill('Moda Cad. No: 1 Daire: 2');

    // Kargo ve ödeme seçenekleri il seçilince yüklenir.
    await page.locator('input[name="shipping_method_id"]').first().check();
    await page.locator('input[name="payment_method"][value="bank_transfer"]').check();
    await page.locator('input[name="accept_preliminary"]').check();
    await page.locator('input[name="accept_distance_sales"]').check();
    await page.locator('form button[type="submit"].btn-primary').last().click();

    await expect(page).toHaveURL(/\/siparis\/TSB-\d{4}-\d{6}/);
    await expect(page.getByText(/Siparişiniz alındı/i)).toBeVisible();
    await expect(page.getByText(/Havale bekleniyor/)).toBeVisible();
});

test('ürün galerisi tam ekran açılır ve Esc ile kapanır', async ({ page }) => {
    await page.goto('/urun/damla-kehribar-33luk-kazaziye-puskullu');
    const trigger = page.locator('[data-gallery-main]').first();
    test.skip((await trigger.count()) === 0, 'Demo üründe görsel yok');
    await trigger.click();
    await expect(page.getByRole('dialog', { name: 'Ürün görselleri' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog', { name: 'Ürün görselleri' })).toBeHidden();
});
