const { defineConfig } = require('@playwright/test');

const baseURL = (process.env.PLAYWRIGHT_BASE_URL || 'http://localhost/lucyFoodProject').replace(/\/?$/, '/');
const slowMo = Number(process.env.PLAYWRIGHT_SLOW_MO || 0);

module.exports = defineConfig({
  testDir: './tests',
  testMatch: '**/*.spec.js',
  fullyParallel: false,
  reporter: 'list',
  use: {
    baseURL,
    browserName: 'chromium',
    headless: process.env.PLAYWRIGHT_HEADLESS !== 'false',
    launchOptions: { slowMo },
  },
});
