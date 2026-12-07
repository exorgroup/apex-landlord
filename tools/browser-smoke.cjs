// Drives the landlord workbench in a real Chromium: errors + screenshots.
// Usage: composer serve, then `node tools/browser-smoke.cjs` (PLAYWRIGHT_PATH may point at another project's playwright).
// It signs in, opens Features and its dialog, and prints every browser error: the check that
// caught a blank page the server-side tests could not see.
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const out = (n) => require('path').join(__dirname, '..', 'build', 'smoke', `${n}.png`);   // gitignored (/build/)

(async () => {
    const browser = await chromium.launch();
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    const problems = [];
    page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`));
    page.on('response', (r) => { if (r.status() >= 400 && !r.request().headers().precognition) problems.push(`HTTP ${r.status()} ${r.request().method()} ${r.url()}`); });
    page.on('console', (m) => { if (['error', 'warning'].includes(m.type()) && !/status of 422/.test(m.text())) problems.push(`console.${m.type()}: ${m.text()}`); });

    await page.goto('http://localhost:8000/login', { waitUntil: 'networkidle' });
    await page.screenshot({ path: out('1-login') });

    await page.locator('input[type="email"]').fill('ann@example.com');
    await page.locator('input[type="password"]').first().fill('password');
    await Promise.all([page.waitForURL('**/dashboard', { timeout: 15000 }).catch(() => {}), page.locator('button[type="submit"]').click()]);
    await page.waitForLoadState('networkidle');
    await page.screenshot({ path: out('2-after-login') });
    console.log('after login:', page.url());

    await page.goto('http://localhost:8000/catalog/features', { waitUntil: 'networkidle' });
    await page.screenshot({ path: out('3-features') });

    const add = page.getByRole('button', { name: 'Add feature' });
    if (await add.count()) {
        await add.click();
        await page.waitForTimeout(900);
        await page.screenshot({ path: out('4-add-dialog') });
    } else {
        problems.push('no "Add feature" button');
    }

    // Coupons: the list, then create one through the form (fixed amount; the offline StripeSync accepts it).
    await page.goto('http://localhost:8000/coupons', { waitUntil: 'networkidle' });
    await page.screenshot({ path: out('5-coupons') });
    await page.getByRole('button', { name: 'Add coupon' }).click();
    await page.waitForTimeout(800);
    const dialog = page.locator('.apex-form');   // ApexForm's modal has no role="dialog" (apex-ui 0.5)
    await dialog.getByLabel(/^Name\b/).fill('Smoke test');
    await dialog.getByLabel(/^Code\b/).fill('smoke-' + Date.now().toString().slice(-5));
    await dialog.getByRole('combobox').first().click(); await page.waitForTimeout(300);   // the Discount select
    await page.getByRole('option', { name: 'Amount off' }).click();
    await page.waitForTimeout(300);
    await dialog.getByLabel(/Amount off/).fill('12.50');
    await page.screenshot({ path: out('6-coupon-dialog') });
    await dialog.getByRole('button', { name: /Save|Create/ }).click();
    await page.waitForTimeout(2500);
    await page.screenshot({ path: out('7-coupon-saved') });
    console.log('coupon row shown:', (await page.getByText('Smoke test').count()) > 0);

    // Every built screen renders (no "Not built yet" placeholder, no browser error).
    for (const [name, path] of [
        ['resources', '/catalog/resources'], ['plans', '/plans'], ['tenants', '/tenants'], ['tenant', '/tenants/acme'], ['signup', '/signup'], ['subscriptions', '/subscriptions'], ['invoices', '/invoices'],
        ['sales-report', '/sales-report'], ['legal', '/legal'], ['legal-edit', '/legal/terms/edit'], ['settings', '/settings'], ['email-templates', '/email-templates'],
    ]) {
        await page.goto(`http://localhost:8000${path}`, { waitUntil: 'networkidle' });
        await page.screenshot({ path: out(`screen-${name}`) });
        if (await page.getByText('Not built yet').count()) problems.push(`${path}: placeholder shown`);
    }

    // Email templates: open the first one in its dialog (the HTML editor + the placeholder list).
    await page.locator('.apex-dt tbody tr').first().click();
    await page.waitForTimeout(900);
    await page.screenshot({ path: out('screen-email-template-dialog') });
    const subject = page.locator('.apex-form').getByLabel(/^Subject\b/);
    const stamp = `Smoke ${Date.now().toString().slice(-5)}`;
    await subject.fill(stamp);
    await page.locator('.apex-form').getByRole('button', { name: /Save/ }).click();
    await page.waitForTimeout(2500);
    console.log('template subject saved:', (await page.getByText(stamp).count()) > 0);

    // Legal: publish the Terms (the body is written in the editor's iframe).
    await page.goto('http://localhost:8000/legal/terms/edit', { waitUntil: 'networkidle' });
    await page.frameLocator('.apex-hed__frame').locator('[contenteditable]').first().click();
    await page.keyboard.type('These are the smoke-test terms.');
    await page.locator('.apex-form').getByRole('button', { name: /Save/ }).click();
    await page.waitForTimeout(2500);
    await page.screenshot({ path: out('screen-legal-published') });
    console.log('terms published:', page.url().endsWith('/legal'), (await page.getByText('v1.0').count()) > 0);

    // Operators: create one (groups multiselect), then the Groups & permissions screen (apex-autentica-ui).
    await page.goto('http://localhost:8000/users', { waitUntil: 'networkidle' });
    await page.screenshot({ path: out('screen-operators') });
    await page.getByRole('button', { name: 'Add operator' }).click();
    await page.waitForTimeout(800);
    const op = page.locator('.apex-form');
    const opEmail = `smoke${Date.now().toString().slice(-5)}@example.com`;
    await op.getByLabel(/^First name\b/).fill('Smoke');
    await op.getByLabel(/^Surname\b/).fill('Operator');
    await op.getByLabel(/^Email address\b/).fill(opEmail);
    await op.getByRole('combobox').first().click();
    await page.waitForTimeout(400);
    await page.getByRole('option', { name: 'Landlord Administrators' }).click();
    await op.getByLabel(/^First name\b/).click();   // closes the dropdown (Escape is not always enough)
    await page.waitForTimeout(300);
    await page.screenshot({ path: out('screen-operator-dialog') });
    await op.getByRole('button', { name: /Save|Create/ }).click();
    await page.waitForTimeout(2500);
    await page.getByPlaceholder('Search name or email').fill(opEmail); await page.waitForTimeout(1500);   // earlier runs fill page 1
    console.log('operator created:', (await page.getByText(opEmail).count()) > 0);

    await page.goto('http://localhost:8000/roles', { waitUntil: 'networkidle' });
    await page.screenshot({ path: out('screen-groups') });
    if (await page.getByText('Not built yet').count()) problems.push('/roles: placeholder shown');

    console.log(problems.length ? problems.join('\n') : 'no browser errors');
    await browser.close();
})();
