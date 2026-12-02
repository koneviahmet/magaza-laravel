import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

/*
 * Erişilebilirlik (WCAG 2.1 AA, axe-core). Kapı: "critical" ve "serious" ihlaller sıfır olmalı;
 * daha düşük etkili bulgular rapora yazılır (docs/TESTING.md).
 */
const PAGES = ['/', '/kategori/tesbihler', '/urun/kuka-tesbih-33luk-gumus-islemeli', '/sepet', '/giris', '/kayit', '/siparis-takip', '/iletisim'];

for (const path of PAGES) {
    test(`erişilebilirlik ${path}`, async ({ page }, testInfo) => {
        await page.goto(path);
        const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
        await testInfo.attach('axe', { body: JSON.stringify(results.violations, null, 2), contentType: 'application/json' });

        const blocking = results.violations.filter((v) => v.impact === 'critical' || v.impact === 'serious');
        expect(blocking.map((v) => `${v.id}: ${v.help} (${v.nodes.length})`)).toEqual([]);
    });
}
