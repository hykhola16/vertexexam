import { spawn } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright-core';

const root = process.cwd();
const screenshotDir = path.join(root, 'artifacts', 'screenshots', 'home-mentor-qa');

const browserPaths = [
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
  'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
];

const viewports = [
  { name: 'mobile', width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 },
  { name: 'tablet', width: 768, height: 1024, isMobile: false, hasTouch: true, deviceScaleFactor: 1.5 },
  { name: 'desktop', width: 1440, height: 1100, isMobile: false, hasTouch: false, deviceScaleFactor: 1 },
];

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
    } catch {
      // retry
    }
    await new Promise((resolve) => setTimeout(resolve, 800));
  }
  throw new Error(`Server did not become ready at ${url}`);
}

async function ensureDir(dirPath) {
  await fs.mkdir(dirPath, { recursive: true });
}

async function login(page) {
  await page.goto('http://127.0.0.1:8000/login');
  await page.fill('#email', 'premium@vertexexam.ai');
  await page.fill('#password', 'password');
  await page.click('text=Log In');
  await page.waitForURL('**/app');
  await page.waitForTimeout(2500);
}

async function captureViewport(browser, viewportConfig) {
  const context = await browser.newContext({
    viewport: { width: viewportConfig.width, height: viewportConfig.height },
    deviceScaleFactor: viewportConfig.deviceScaleFactor,
    isMobile: viewportConfig.isMobile,
    hasTouch: viewportConfig.hasTouch,
  });

  try {
    const page = await context.newPage();
    page.on('console', (message) => {
      if (['error', 'warning'].includes(message.type())) {
        console.log(`[${viewportConfig.name}] console ${message.type()}: ${message.text()}`);
      }
    });
    page.on('pageerror', (error) => {
      console.log(`[${viewportConfig.name}] pageerror: ${error.message}`);
    });

    await login(page);

    await page.goto('http://127.0.0.1:8000/app');
    await page.waitForFunction(
      () => document.body.innerText.includes('Refer') || document.querySelector('.ve-home-page') || document.querySelector('.home-banner-shell'),
      {},
      { timeout: 30000 }
    );
    await page.waitForTimeout(1800);
    await page.screenshot({
      path: path.join(screenshotDir, `home-${viewportConfig.name}.png`),
      fullPage: true,
    });

    await page.goto('http://127.0.0.1:8000/app/practice');
    await page.waitForFunction(
      () => document.body.innerText.includes('Mentor') || document.querySelector('.ve-mentor-page'),
      {},
      { timeout: 30000 }
    );
    await page.waitForTimeout(1800);
    await page.screenshot({
      path: path.join(screenshotDir, `mentor-${viewportConfig.name}.png`),
      fullPage: true,
    });

    const themeColor = await page.locator('meta[name="theme-color"]').getAttribute('content');
    console.log(`[${viewportConfig.name}] mentor theme-color: ${themeColor}`);
  } finally {
    await context.close();
  }
}

async function main() {
  await ensureDir(screenshotDir);

  const executablePath = (
    await Promise.all(
      browserPaths.map(async (candidate) => (await exists(candidate) ? candidate : null))
    )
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
      for (const viewportConfig of viewports) {
        await captureViewport(browser, viewportConfig);
      }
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
