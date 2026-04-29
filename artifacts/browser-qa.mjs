import { spawn } from 'node:child_process';
import fs from 'node:fs/promises';
import path from 'node:path';
import { chromium } from 'playwright-core';

const root = process.cwd();
const screenshotDir = path.join(root, 'artifacts', 'screenshots');

const browserPaths = [
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
  'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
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
      await new Promise((resolve) => setTimeout(resolve, 800));
    }
  }

  throw new Error(`Server did not become ready at ${url}`);
}

async function main() {
  const executablePath = (await Promise.all(browserPaths.map(async (candidate) => (await exists(candidate) ? candidate : null)))).find(Boolean);
  if (!executablePath) {
    throw new Error('No Chrome or Edge executable found for browser QA.');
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
      const mobile = await browser.newContext({
        viewport: { width: 390, height: 844 },
        deviceScaleFactor: 2,
        isMobile: true,
        hasTouch: true,
      });

      const studentPage = await mobile.newPage();
      studentPage.on('pageerror', (error) => console.log('student pageerror:', error.message));
      studentPage.on('console', (message) => {
        if (['error', 'warning'].includes(message.type())) {
          console.log(`student console ${message.type()}:`, message.text());
        }
      });
      await studentPage.goto('http://127.0.0.1:8000/login');
      await studentPage.fill('#email', 'premium@vertexexam.ai');
      await studentPage.fill('#password', 'password');
      await studentPage.click('text=Log In');
      await studentPage.waitForURL('**/app');
      await studentPage.waitForTimeout(2500);
      await studentPage.screenshot({ path: path.join(screenshotDir, 'student-home.png'), fullPage: true });

      await studentPage.goto('http://127.0.0.1:8000/app/practice');
      await studentPage.waitForFunction(
        () => document.body.innerText.includes('Mentor') && document.body.innerText.includes('Improve by Subject'),
        {},
        { timeout: 30000 }
      );
      await studentPage.waitForTimeout(1500);
      await studentPage.screenshot({ path: path.join(screenshotDir, 'student-practice.png'), fullPage: true });
      const startLocator = studentPage.locator('button').filter({ hasText: 'Start' }).first();
      if (await startLocator.count()) {
        await startLocator.click();
        await studentPage.waitForTimeout(2500);
        await studentPage.screenshot({ path: path.join(screenshotDir, 'student-practice-session.png'), fullPage: true });
      }

      await studentPage.goto('http://127.0.0.1:8000/app/mock');
      await studentPage.waitForTimeout(2000);
      await studentPage.screenshot({ path: path.join(screenshotDir, 'student-mock.png'), fullPage: true });

      await studentPage.goto('http://127.0.0.1:8000/app/revision');
      await studentPage.waitForTimeout(2000);
      await studentPage.screenshot({ path: path.join(screenshotDir, 'student-revision.png'), fullPage: true });

      await studentPage.goto('http://127.0.0.1:8000/app/progress');
      await studentPage.waitForTimeout(2000);
      await studentPage.screenshot({ path: path.join(screenshotDir, 'student-progress.png'), fullPage: true });

      await studentPage.goto('http://127.0.0.1:8000/app/profile');
      await studentPage.waitForTimeout(2000);
      await studentPage.screenshot({ path: path.join(screenshotDir, 'student-profile.png'), fullPage: true });

      const desktop = await browser.newContext({
        viewport: { width: 1440, height: 1000 },
      });

      const adminPage = await desktop.newPage();
      await adminPage.goto('http://127.0.0.1:8000/login');
      await adminPage.fill('#email', 'admin@vertexexam.ai');
      await adminPage.fill('#password', 'password');
      await adminPage.click('text=Log In');
      await adminPage.waitForFunction(() => window.location.pathname.startsWith('/admin') || window.location.pathname.startsWith('/app'), {}, { timeout: 30000 });
      await adminPage.waitForTimeout(2000);
      await adminPage.screenshot({ path: path.join(screenshotDir, 'admin-dashboard.png'), fullPage: true });

      for (const [route, fileName] of [
        ['/admin/questions', 'admin-questions.png'],
        ['/admin/exams', 'admin-exams.png'],
        ['/admin/students', 'admin-students.png'],
        ['/admin/pricing', 'admin-pricing.png'],
        ['/admin/referrals', 'admin-referrals.png'],
        ['/admin/settings', 'admin-settings.png'],
      ]) {
        await adminPage.goto(`http://127.0.0.1:8000${route}`);
        await adminPage.waitForTimeout(1500);
        await adminPage.screenshot({ path: path.join(screenshotDir, fileName), fullPage: true });
      }

      console.log('Browser QA finished successfully.');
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
