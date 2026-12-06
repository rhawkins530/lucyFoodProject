const { test, expect } = require('@playwright/test');
const { regularUsername, regularPassword, signIn } = require('./reportTestUtils');

test('users without report permission cannot open Create Reports', async ({ page }) => {
  test.skip(!regularUsername || !regularPassword, 'Set PLAYWRIGHT_USERNAME and PLAYWRIGHT_PASSWORD to run the permission test.');

  await signIn(page, regularUsername, regularPassword);
  const createCard = page.locator('.content-box-test').filter({ hasText: 'Create reports of various types.' });
  await expect(createCard).toHaveCount(0);

  await page.goto('createReports.php');
  await expect(page).toHaveURL(/\/index\.php(?:[?#]|$)/);
  await expect(page.getByRole('heading', { name: 'Warehouse Management Dashboard' })).toBeVisible();
  await expect(page.locator('form.inventory-report')).toHaveCount(0);
});
