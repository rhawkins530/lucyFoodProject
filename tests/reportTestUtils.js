const { expect } = require('@playwright/test');

const adminUsername = process.env.PLAYWRIGHT_ADMIN_USERNAME || 'PlaywrightAdmin';
const adminPassword = process.env.PLAYWRIGHT_ADMIN_PASSWORD || process.env.PLAYWRIGHT_PASSWORD;
const regularUsername = process.env.PLAYWRIGHT_USERNAME;
const regularPassword = process.env.PLAYWRIGHT_PASSWORD;

async function signIn(page, username, password) {
  await page.goto('login.php');
  await page.getByPlaceholder('Enter your username').fill(username);
  await page.getByPlaceholder('Enter your password').fill(password);
  await page.getByRole('button', { name: 'Login' }).click();
  await expect(page).toHaveURL(/\/index\.php(?:[?#]|$)/);
}

async function getExistingReportLinks(page, reportType) {
  await page.goto('viewReports.php');

  if (await page.locator('#reportTable').count() === 0) {
    await page.goto('index.php');
    return [];
  }

  await page.locator('#typeSelect').selectOption(reportType);
  const links = await page.locator('#reportBody tr.report-row:visible').evaluateAll(rows =>
    rows.map(row => row.dataset.href)
  );
  await page.goto('index.php');
  return links;
}

async function openReportForm(page, reportType) {
  await page.goto('index.php');
  const createCard = page.locator('.content-box-test').filter({ hasText: 'Create reports of various types.' });
  await expect(createCard).toBeVisible();
  await createCard.click();
  await expect(page).toHaveURL(/\/createReports\.php(?:[?#]|$)/);
  await page.getByRole('button', { name: `Generate ${reportType}`, exact: true }).click();

  const form = page.locator('form.inventory-report');
  await expect(form.locator('h2')).toHaveText(reportType);
  return form;
}

async function prepareBoundaryRows(form) {
  const rows = form.locator('.report-table tbody tr');
  const rowCount = await rows.count();
  expect(rowCount).toBeGreaterThan(0);

  for (let index = 0; index < rowCount; index += 1) {
    const row = rows.nth(index);
    await row.locator('select[name$="[location]"]').selectOption(index % 2 === 0 ? 'Annex' : 'Main');
    await row.locator('input[name$="[weight]"]').fill('0');
  }

  return { rows, rowCount };
}

function watchGenerateRequests(page) {
  let count = 0;
  page.on('request', request => {
    if (request.method() === 'POST' && new URL(request.url()).pathname.endsWith('/createReports.php')) {
      count += 1;
    }
  });
  return () => count;
}

async function expectSubmissionBlocked(page, form, getPostCount) {
  await form.getByRole('button', { name: 'Generate Report' }).click();
  await expect(page).toHaveURL(/\/createReports\.php(?:[?#]|$)/);
  expect(getPostCount()).toBe(0);
}

async function verifyDateRangeBoundaries(page, form, getPostCount, dates) {
  const fromDate = form.locator('#from-date');
  const toDate = form.locator('#to-date');

  await fromDate.fill(dates.start);
  await toDate.fill(dates.end);
  await expect(toDate).toHaveAttribute('min', dates.start);
  await expect(fromDate).toHaveAttribute('max', dates.end);

  await toDate.fill(dates.start);
  expect(await fromDate.evaluate(input => input.validity.valid)).toBe(true);
  expect(await toDate.evaluate(input => input.validity.valid)).toBe(true);
  await toDate.fill(dates.end);

  await toDate.fill(dates.beforeStart);
  expect(await toDate.evaluate(input => input.validity.rangeUnderflow)).toBe(true);
  await expectSubmissionBlocked(page, form, getPostCount);
  await fromDate.fill(dates.start);
  await toDate.fill(dates.end);

  await fromDate.fill(dates.afterEnd);
  expect(await fromDate.evaluate(input => input.validity.rangeOverflow)).toBe(true);
  await expectSubmissionBlocked(page, form, getPostCount);

  await fromDate.fill(dates.start);
  await toDate.fill(dates.end);
  expect(await fromDate.evaluate(input => input.validity.valid)).toBe(true);
  expect(await toDate.evaluate(input => input.validity.valid)).toBe(true);
}

async function verifyReportInViewer(page, reportType, previousLinks) {
  await page.goto('index.php');
  const viewCard = page.locator('.content-box-test').filter({ hasText: 'View reports of various types.' });
  await expect(viewCard).toBeVisible();
  await viewCard.click();
  await expect(page).toHaveURL(/\/viewReports\.php(?:[?#]|$)/);

  const typeSelect = page.locator('#typeSelect');
  await typeSelect.selectOption(reportType);
  const matchingRows = page.locator('#reportBody tr.report-row:visible');
  await expect(matchingRows).toHaveCount(previousLinks.length + 1);
  await expect(page.locator('#noReportsRow')).toBeHidden();

  const matchingLinks = await matchingRows.evaluateAll(rows => rows.map(row => row.dataset.href));
  const newLinks = matchingLinks.filter(link => !previousLinks.includes(link));
  expect(newLinks).toHaveLength(1);
  const generatedLink = newLinks[0];

  await typeSelect.selectOption('all');
  const allRows = page.locator('#reportBody tr.report-row:visible');
  const initialTypes = await allRows.evaluateAll(rows => rows.map(row => row.dataset.type));
  const compare = (left, right) => left.localeCompare(right, undefined, { sensitivity: 'base' });
  const typeHeader = page.locator('th[data-sort="type"]');

  await typeHeader.click();
  await expect(typeHeader.locator('.arrow')).toHaveText('▲');
  const ascendingTypes = await allRows.evaluateAll(rows => rows.map(row => row.dataset.type));
  expect(ascendingTypes).toEqual([...initialTypes].sort(compare));

  await typeHeader.click();
  await expect(typeHeader.locator('.arrow')).toHaveText('▼');
  const descendingTypes = await allRows.evaluateAll(rows => rows.map(row => row.dataset.type));
  expect(descendingTypes).toEqual([...ascendingTypes].sort((left, right) => compare(right, left)));

  const dateHeader = page.locator('th[data-sort="date"]');
  await dateHeader.click();
  await expect(dateHeader.locator('.arrow')).toHaveText('▼');
  const descendingDates = await allRows.evaluateAll(rows => rows.map(row => row.dataset.date));
  expect(descendingDates).toEqual([...descendingDates].sort((left, right) => compare(right, left)));

  await dateHeader.click();
  await expect(dateHeader.locator('.arrow')).toHaveText('▲');
  const ascendingDates = await allRows.evaluateAll(rows => rows.map(row => row.dataset.date));
  expect(ascendingDates).toEqual([...ascendingDates].sort(compare));

  await dateHeader.click();
  await typeSelect.selectOption(reportType);
  const createdRow = page.locator(`#reportBody tr.report-row[data-href="${generatedLink}"]`);
  await expect(createdRow).toBeVisible();
  await createdRow.getByRole('link').click();

  await expect(page).toHaveURL(/\/viewReportDetails\.php\?id=\d+/);
  await expect(page).toHaveTitle('Report Details | CCDA');
  await expect(page.locator('.detail-row').filter({ hasText: 'Report Type:' })).toContainText(reportType);

  const reportId = new URL(page.url()).searchParams.get('id');
  const downloadLink = page.getByRole('link', { name: 'Download PDF' });
  await expect(downloadLink).toBeVisible();
  const pdfHref = await downloadLink.getAttribute('href');
  expect(pdfHref).toContain(`/pdfs/${reportId}-`);

  const pdfResponse = await page.request.get(new URL(pdfHref, page.url()).toString());
  expect(pdfResponse.ok()).toBe(true);
  expect(pdfResponse.headers()['content-type']).toContain('application/pdf');
  expect((await pdfResponse.body()).subarray(0, 5).toString()).toBe('%PDF-');

  await page.getByRole('link', { name: /Back to Reports/ }).click();
  await expect(page).toHaveURL(/\/viewReports\.php(?:[?#]|$)/);
}

async function generateAndVerify(page, form, reportType, previousLinks, getPostCount) {
  await form.getByRole('button', { name: 'Generate Report' }).click();
  await expect(page).toHaveURL(/\/createReports\.php\?generated=1/);
  await expect(page.getByText('Your report has been generated.')).toBeVisible();
  expect(getPostCount()).toBe(1);

  await page.reload();
  await expect(page.getByText('Your report has been generated.')).toBeVisible();
  expect(getPostCount()).toBe(1);

  await verifyReportInViewer(page, reportType, previousLinks);
}

module.exports = {
  adminUsername,
  adminPassword,
  regularUsername,
  regularPassword,
  signIn,
  getExistingReportLinks,
  openReportForm,
  prepareBoundaryRows,
  watchGenerateRequests,
  expectSubmissionBlocked,
  verifyDateRangeBoundaries,
  verifyReportInViewer,
  generateAndVerify,
};
