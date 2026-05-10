import { chromium } from 'playwright-core';

const baseUrl = process.env.VERTEX_BASE_URL || 'http://127.0.0.1:8000';
const email = process.env.VERTEX_ADMIN_EMAIL || 'admin@vertexexam.ai';
const password = process.env.VERTEX_ADMIN_PASSWORD || 'password';
const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';

const browser = await chromium.launch({
  executablePath: chromePath,
  headless: true,
  args: ['--disable-gpu', '--no-sandbox'],
});

const page = await browser.newPage({ viewport: { width: 1440, height: 1400 } });

try {
  await page.goto(`${baseUrl}/admin/login`, { waitUntil: 'networkidle', timeout: 30000 });

  await page.fill('input[name="email"]', email);
  await page.fill('input[name="password"]', password);
  await page.click('form button');

  await page.waitForURL(/admin/, { timeout: 30000 });
  await page.goto(`${baseUrl}/admin/taxonomy/questions/bulk`, { waitUntil: 'networkidle', timeout: 30000 });

  await page.screenshot({
    path: 'artifacts/bulk-questions-page.png',
    fullPage: true,
  });

  const details = await page.evaluate(() => {
    const textarea = document.querySelector('textarea[name="json_payload"]');
    const label = textarea?.closest('label');
    const formSection = textarea?.closest('.grid');

    return {
      pageTitle: document.title,
      textareaExists: Boolean(textarea),
      textareaVisible: Boolean(textarea && textarea.offsetParent),
      textareaRect: textarea ? textarea.getBoundingClientRect().toJSON() : null,
      textareaValueLength: textarea ? textarea.value.length : null,
      labelRect: label ? label.getBoundingClientRect().toJSON() : null,
      formSectionRect: formSection ? formSection.getBoundingClientRect().toJSON() : null,
      pageTextIncludesJsonPayload: document.body.innerText.includes('JSON payload'),
    };
  });

  console.log(JSON.stringify(details, null, 2));
} finally {
  await browser.close();
}
