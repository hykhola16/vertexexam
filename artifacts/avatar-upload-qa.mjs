import { spawn } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright-core';

const root = process.cwd();
const browserPaths = [
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
  'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
];

const tempImagePath = path.join(root, 'artifacts', 'avatar-upload-test.png');
const screenshotPath = path.join(root, 'artifacts', 'screenshots', 'avatar-upload-profile.png');

async function exists(filePath) {
  try {
    await fs.access(filePath);
    return true;
  } catch {
    return false;
  }
}

async function waitForServer(url, timeoutMs = 30000) {
  const started = Date.now();
  while (Date.now() - started < timeoutMs) {
    try {
      const response = await fetch(url);
      if (response.ok) return;
    } catch {}
    await new Promise((resolve) => setTimeout(resolve, 800));
  }
  throw new Error(`Server did not become ready at ${url}`);
}

async function ensureFile() {
  await fs.mkdir(path.dirname(tempImagePath), { recursive: true });
  await fs.mkdir(path.dirname(screenshotPath), { recursive: true });
  const pngBuffer = Buffer.from([
    0x89,0x50,0x4E,0x47,0x0D,0x0A,0x1A,0x0A,0x00,0x00,0x00,0x0D,0x49,0x48,0x44,0x52,
    0x00,0x00,0x00,0x01,0x00,0x00,0x00,0x01,0x08,0x06,0x00,0x00,0x00,0x1F,0x15,0xC4,
    0x89,0x00,0x00,0x00,0x0D,0x49,0x44,0x41,0x54,0x78,0x9C,0x63,0xF8,0xCF,0xC0,0xF0,
    0x1F,0x00,0x05,0x00,0x01,0xFF,0x89,0x99,0x3D,0x1D,0x00,0x00,0x00,0x00,0x49,0x45,
    0x4E,0x44,0xAE,0x42,0x60,0x82,
  ]);
  await fs.writeFile(tempImagePath, pngBuffer);
}

async function login(page) {
  await page.goto('http://127.0.0.1:8000/login');
  await page.fill('#email', 'premium@vertexexam.ai');
  await page.fill('#password', 'password');
  await page.click('text=Log In');
  await page.waitForURL('**/app');
  await page.waitForTimeout(2000);
}

async function main() {
  await ensureFile();

  const executablePath = (
    await Promise.all(browserPaths.map(async (candidate) => (await exists(candidate) ? candidate : null)))
  ).find(Boolean);

  if (!executablePath) {
    throw new Error('No Chrome or Edge executable found for QA.');
  }

  const server = spawn('C:\\xampp\\php\\php.exe', ['-S', '127.0.0.1:8000', '-t', 'public', 'server.php'], {
    cwd: root,
    stdio: 'ignore',
  });

  try {
    await waitForServer('http://127.0.0.1:8000/login');

    const browser = await chromium.launch({
      executablePath,
      headless: true,
    });

    try {
      const context = await browser.newContext({
        viewport: { width: 390, height: 844 },
        deviceScaleFactor: 2,
      });
      const page = await context.newPage();
      const profileResponses = [];

      page.on('response', async (response) => {
        const url = response.url();
        if (!url.includes('/student-api/profile') && !url.includes('/student-api/bootstrap')) {
          return;
        }

        let body = null;
        try {
          body = await response.text();
        } catch {}

        profileResponses.push({
          url,
          status: response.status(),
          body,
        });
      });

      await login(page);
      await page.goto('http://127.0.0.1:8000/app');
      await page.waitForTimeout(1800);
      await page.click('a[href="/profile"], button[aria-label="Profile"]');
      await page.waitForTimeout(1200);
      await page.click('text=Edit Profile');
      await page.waitForTimeout(600);

      await page.setInputFiles('input[type="file"]', tempImagePath);
      await page.waitForTimeout(500);
      await page.click('text=Save Changes');
      await page.waitForTimeout(3500);

      const notice = await page.locator('text=Profile updated successfully.').count().catch(() => 0);
      const errorText = await page.locator('text=Unable to update profile.').count().catch(() => 0);
      const avatarSrc = await page.locator('img').nth(0).getAttribute('src').catch(() => null);

      await page.screenshot({ path: screenshotPath, fullPage: true });

      console.log(JSON.stringify({
        notice,
        errorText,
        avatarSrc,
        screenshotPath,
        profileResponses,
      }, null, 2));

      await context.close();
    } finally {
      await browser.close();
    }
  } finally {
    server.kill('SIGTERM');
  }
}

main().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
